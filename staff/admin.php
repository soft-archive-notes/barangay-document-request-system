<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/accounts.php";

enforce_session_timeout($pdo);

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Admins only.");
}

make_log_table($pdo);
$error = "";
$currentId = (int) $_SESSION["staff_id"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $accountAction = (string) ($_POST["account_action"] ?? "add_staff");

    try {
        if ($accountAction === "add_staff") {
            $username = trim((string) ($_POST["username"] ?? ""));
            $password = (string) ($_POST["password"] ?? "");
            if (!valid_staff_username($username)) {
                $error = "Username must be 3-50 characters using letters, numbers, dots, underscores, or hyphens.";
            } elseif (($policyError = password_policy_error($password, $username)) !== null) {
                $error = $policyError;
            } else {
                $columns = db_table_columns($pdo, "staff");
                if (in_array("must_change_password", $columns, true)) {
                    $stmt = $pdo->prepare(
                        "INSERT INTO staff (username, password_hash, role, must_change_password) VALUES (?, ?, 'staff', 1)"
                    );
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO staff (username, password_hash, role) VALUES (?, ?, 'staff')"
                    );
                }
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
                log_action($pdo, "added staff " . $username);
                header("Location: admin.php?done=added");
                exit;
            }
        } else {
            $targetId = (int) ($_POST["staff_id"] ?? 0);
            $target = $targetId > 0 ? auth_load_account($pdo, $targetId) : null;
            if (!$target) {
                $error = "That staff account could not be found.";
            } else {
                $columns = db_table_columns($pdo, "staff");
                $hasStatus = in_array("status", $columns, true);
                $hasVersion = in_array("session_version", $columns, true);

                if ($accountAction === "reset_password") {
                    if ($targetId === $currentId) {
                        $error = "Use My Account to change your own password.";
                    } else {
                        $newPassword = (string) ($_POST["password"] ?? "");
                        $policyError = password_policy_error($newPassword, $target["username"]);
                        if ($policyError !== null) {
                            $error = $policyError;
                        } else {
                            $sets = ["password_hash = ?"];
                            if (in_array("must_change_password", $columns, true)) {
                                $sets[] = "must_change_password = 1";
                            }
                            if ($hasVersion) {
                                $sets[] = "session_version = session_version + 1";
                            }
                            $params = [password_hash($newPassword, PASSWORD_DEFAULT), $targetId];
                            $pdo->prepare("UPDATE staff SET " . implode(", ", $sets) . " WHERE id = ?")
                                ->execute($params);
                            log_action($pdo, "reset password for " . $target["username"]);
                            header("Location: admin.php?done=reset");
                            exit;
                        }
                    }
                } elseif ($accountAction === "toggle_status") {
                    if (!$hasStatus) {
                        $error = "Account status is not available until the database migration is applied.";
                    } elseif ($targetId === $currentId) {
                        $error = "You cannot disable your own account.";
                    } else {
                        $newStatus = $target["status"] === "active" ? "disabled" : "active";
                        if ($newStatus === "disabled"
                            && $target["role"] === "admin"
                            && count_active_admins($pdo, $targetId) === 0) {
                            $error = "At least one active admin account must remain.";
                        } else {
                            $sets = ["status = ?"];
                            if ($hasVersion) {
                                $sets[] = "session_version = session_version + 1";
                            }
                            $params = [$newStatus, $targetId];
                            $pdo->prepare("UPDATE staff SET " . implode(", ", $sets) . " WHERE id = ?")
                                ->execute($params);
                            log_action($pdo, ($newStatus === "disabled" ? "disabled staff " : "enabled staff ") . $target["username"]);
                            header("Location: admin.php?done=" . ($newStatus === "disabled" ? "disabled" : "enabled"));
                            exit;
                        }
                    }
                } elseif ($accountAction === "change_role") {
                    $newRole = (string) ($_POST["role"] ?? "");
                    if (!in_array($newRole, ["staff", "admin"], true)) {
                        $error = "Invalid role.";
                    } elseif ($newRole === $target["role"]) {
                        $error = "That account already has the " . $newRole . " role.";
                    } elseif ($target["role"] === "admin"
                        && $newRole !== "admin"
                        && count_active_admins($pdo, $targetId) === 0) {
                        $error = "At least one active admin account must remain.";
                    } else {
                        $sets = ["role = ?"];
                        if ($hasVersion) {
                            $sets[] = "session_version = session_version + 1";
                        }
                        $params = [$newRole, $targetId];
                        $pdo->prepare("UPDATE staff SET " . implode(", ", $sets) . " WHERE id = ?")
                            ->execute($params);
                        log_action($pdo, "changed role " . $target["username"] . " to " . $newRole);
                        if ($targetId === $currentId) {
                            $_SESSION["role"] = $newRole;
                            $updated = auth_load_account($pdo, $currentId);
                            if ($updated && $updated["session_version"] !== null) {
                                $_SESSION["session_version"] = $updated["session_version"];
                            }
                            header("Location: dashboard.php");
                            exit;
                        }
                        header("Location: admin.php?done=role");
                        exit;
                    }
                } else {
                    $error = "Unknown account action.";
                }
            }
        }
    } catch (PDOException $e) {
        error_log("Admin account action failed: " . $e->getMessage());
        if (($e->getCode() ?? "") === "23000") {
            $error = "That username is already taken.";
        } else {
            $error = "Could not complete the account change. Please try again.";
        }
    } catch (Throwable $e) {
        error_log("Admin account action failed: " . $e->getMessage());
        $error = "Could not complete the account change. Please try again.";
    }
}

$doneMessages = [
    "added" => "Staff account added. The new user must change the temporary password at first login.",
    "reset" => "Password reset. The user must choose a new password at next login and other sessions were signed out.",
    "disabled" => "Account disabled and its sessions were ended.",
    "enabled" => "Account enabled again.",
    "role" => "Role updated. Other sessions for that user were signed out.",
];
$doneKey = isset($_GET["done"]) ? (string) $_GET["done"] : "";
$accounts = $pdo->query("SELECT * FROM staff ORDER BY username")->fetchAll();

page_top("Admin");
?>
<style>
  @media (min-width: 720px) {
    .admin-top { display: grid; grid-template-columns: 1.1fr 0.9fr; gap: 16px; align-items: start; }
  }
  .account-card {
    padding: 12px 0;
    border-bottom: 1px solid var(--line-soft);
  }
  .account-card:last-child { border-bottom: 0; padding-bottom: 0; }
  .account-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
  .account-name { font-weight: 700; font-size: 0.94rem; overflow-wrap: anywhere; }
  .account-sub { display: block; margin-top: 2px; font-size: 0.74rem; color: var(--label); font-weight: 400; }
  .badges { display: inline-flex; gap: 6px; flex-wrap: wrap; }
  .role-badge {
    display: inline-block;
    padding: 2px 9px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    white-space: nowrap;
    flex-shrink: 0;
  }
  .role-admin { background: rgba(198,138,18,0.14); color: var(--gold); border: 1px solid rgba(198,138,18,0.35); }
  .role-staff { background: var(--surface-soft); color: var(--accent); border: 1px solid var(--line); }
  .role-disabled { background: var(--bad-bg); color: var(--bad); border: 1px solid var(--bad-line); }
  .role-active { background: #e7f6ec; color: #156936; border: 1px solid #b7e0c4; }
  .account-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 9px; align-items: center; }
  .inline-form { display: inline-flex; gap: 6px; margin: 0; align-items: center; flex-wrap: wrap; }
  .inline-form input[type="password"], .inline-form select {
    width: auto; max-width: 170px; padding: 7px 9px; font-size: 0.82rem; border-radius: 7px; min-height: 0;
  }
  .inline-form button, .small-btn { padding: 7px 11px; font-size: 0.8rem; border-radius: 7px; }
  .small-btn.secondary { background: var(--surface-soft); color: var(--accent); border: 1px solid var(--line); }
  .small-btn.danger { background: var(--bad); color: #fff; }
  .small-btn.warn { background: #fff6e0; color: #8a5300; border: 1px solid #f2d18b; }
  .log-row { padding: 10px 0; border-bottom: 1px solid var(--line-soft); }
  .log-row:last-child { border-bottom: 0; padding-bottom: 0; }
  .log-line { font-size: 0.9rem; line-height: 1.45; overflow-wrap: anywhere; }
  .log-ref {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.84rem;
    font-weight: 700;
    color: var(--accent);
  }
  .log-time { display: block; margin-top: 3px; font-size: 0.76rem; color: var(--label); }
  .empty { text-align: center; color: var(--label); font-size: 0.9rem; padding: 10px 0; margin: 0; }
  .account-ok {
    margin: 0 0 14px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #e7f6ec;
    color: #156936;
    border: 1px solid #b7e0c4;
    font-size: 0.88rem;
  }
  .hint-text { display: block; margin-top: 5px; font-size: 0.78rem; color: var(--label); }
</style>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
<?php if ($doneKey !== "" && isset($doneMessages[$doneKey]) && $error === ""): ?>
  <p class="account-ok"><?= h($doneMessages[$doneKey]) ?></p>
<?php endif; ?>

<div style="margin-bottom:14px; display:flex; gap:10px; flex-wrap:wrap;">
  <a class="nav-btn" href="dashboard.php">&larr; Back to requests</a>
  <a class="nav-btn" href="logs.php">Activity Log</a>
  <a class="nav-btn" href="reports.php">Monthly Report</a>
  <a class="nav-btn" href="retention.php">Data Retention</a>
  <a class="nav-btn" href="settings.php">Barangay Settings</a>
  <a class="nav-btn" href="profile.php">Profile &amp; Branding</a>
  <a class="nav-btn" href="backup.php">Backup &amp; Continuity</a>
  <a class="nav-btn" href="release-log.php">Daily Release Log</a>
  <a class="nav-btn" href="db-upgrade.php">Database Upgrade</a>
</div>

<div class="admin-top">
  <section class="group-card">
    <h2 class="group-title">Add Staff Account</h2>
    <form method="post">
      <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="account_action" value="add_staff">
      <div class="grid-2">
        <label>
          <span class="field-label">Username</span>
          <input name="username" required minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]{3,50}" autocomplete="off">
        </label>
        <label>
          <span class="field-label">Temporary password</span>
          <input type="password" name="password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password">
          <span class="hint-text"><?= h(PASSWORD_POLICY_HINT) ?> The user must change it at first login.</span>
        </label>
      </div>
      <div class="actions-row">
        <button type="submit">Add staff</button>
      </div>
    </form>
  </section>

  <section class="group-card">
    <h2 class="group-title">Accounts</h2>
    <?php if (!$accounts): ?>
      <p class="empty">No staff accounts found.</p>
    <?php else: ?>
      <?php foreach ($accounts as $s):
        $sid = (int) $s["id"];
        $sRole = (string) ($s["role"] ?? "staff");
        $sStatus = isset($s["status"]) ? (string) $s["status"] : "active";
        $isSelf = $sid === $currentId;
        $roleClass = $sRole === "admin" ? "role-admin" : "role-staff";
        $subParts = [];
        if (!empty($s["created_at"])) { $subParts[] = "Added " . $s["created_at"]; }
        if (!empty($s["last_login_at"])) { $subParts[] = "Last login " . $s["last_login_at"]; }
      ?>
        <div class="account-card">
          <div class="account-row">
            <span class="account-name">
              <?= h($s["username"]) ?><?= $isSelf ? ' <span style="font-weight:400;color:var(--label);font-size:0.78rem;">(you)</span>' : '' ?>
              <?php if ($subParts): ?><span class="account-sub"><?= h(implode(" · ", $subParts)) ?></span><?php endif; ?>
            </span>
            <span class="badges">
              <span class="role-badge <?= $roleClass ?>"><?= h($sRole) ?></span>
              <span class="role-badge <?= $sStatus === "active" ? "role-active" : "role-disabled" ?>"><?= h($sStatus) ?></span>
            </span>
          </div>
          <div class="account-actions">
            <form method="post" class="inline-form">
              <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="account_action" value="change_role">
              <input type="hidden" name="staff_id" value="<?= $sid ?>">
              <select name="role" aria-label="Role for <?= h($s["username"]) ?>">
                <option value="staff" <?= $sRole === "staff" ? "selected" : "" ?>>staff</option>
                <option value="admin" <?= $sRole === "admin" ? "selected" : "" ?>>admin</option>
              </select>
              <button type="submit" class="small-btn secondary">Save role</button>
            </form>

            <form method="post" class="inline-form">
              <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="account_action" value="toggle_status">
              <input type="hidden" name="staff_id" value="<?= $sid ?>">
              <?php if ($sStatus === "active"): ?>
                <button type="submit" class="small-btn danger" <?= $isSelf ? 'disabled title="You cannot disable your own account"' : 'onclick="return confirm(\'Disable this account and sign it out everywhere?\')"' ?>>Disable</button>
              <?php else: ?>
                <button type="submit" class="small-btn secondary">Enable</button>
              <?php endif; ?>
            </form>

            <?php if (!$isSelf): ?>
              <form method="post" class="inline-form">
                <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="account_action" value="reset_password">
                <input type="hidden" name="staff_id" value="<?= $sid ?>">
                <input type="password" name="password" required minlength="<?= PASSWORD_MIN_LENGTH ?>" placeholder="Temporary password" autocomplete="new-password" aria-label="Temporary password for <?= h($s["username"]) ?>">
                <button type="submit" class="small-btn warn" onclick="return confirm('Reset this user\'s password and sign them out everywhere?')">Reset password</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
</div>

<section class="group-card">
  <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px;">
    <h2 class="group-title" style="margin:0;">Recent Activity</h2>
    <a class="nav-btn" href="logs.php">View all &amp; export &rarr;</a>
  </div>
  <?php
  $logs = $pdo->query("SELECT * FROM logs ORDER BY id DESC LIMIT 50")->fetchAll();
  if (!$logs):
  ?>
    <p class="empty">No activity logged yet.</p>
  <?php else: ?>
    <?php foreach ($logs as $log):
      $reqNum = trim((string) ($log["request_number"] ?? ""));
    ?>
      <div class="log-row">
        <div class="log-line">
          <strong><?= h($log["username"]) ?></strong> <?= h($log["action"]) ?>
          <?php if ($reqNum !== ""): ?><span class="log-ref"><?= h($reqNum) ?></span><?php endif; ?>
        </div>
        <small class="log-time"><?= h($log["created_at"]) ?></small>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
<?php
page_bottom();
