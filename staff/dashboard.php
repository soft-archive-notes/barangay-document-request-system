<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/document.php";
require_once __DIR__ . "/../config/rejection.php";
require_once __DIR__ . "/../config/verification.php";

enforce_session_timeout($pdo);
date_default_timezone_set("Asia/Manila");

// Security: only logged-in staff reach anything below, including POST actions
if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}
$role = strtolower((string) ($_SESSION["role"] ?? "staff"));

$requestCols = db_table_columns($pdo, "requests");
$hasRemarks = in_array("remarks", $requestCols, true)
    && in_array("processed_by", $requestCols, true)
    && in_array("processed_at", $requestCols, true);

if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "update_office_status") {
    check_token();
    $new_status = normalize_office_status((string) ($_POST["office_status"] ?? "open"));
    $new_note = (string) ($_POST["office_note"] ?? "");
    $office_note_defaults = [
        "open" => "Office is currently accepting requests.",
        "limited" => "Limited service today (field duty). You can still submit a request and claim it later.",
        "closed" => "Office is currently closed, but you can still submit a request. Please come again tomorrow.",
    ];
    if (trim($new_note) === "") { $new_note = $office_note_defaults[$new_status] ?? ""; }
    $actor = (string) ($_SESSION["username"] ?? "staff");
    set_office_status($pdo, $new_status, $new_note, $actor);
    $summary = "set office status: " . $new_status . ($new_note !== "" ? " — " . $new_note : "");
    log_action($pdo, mb_substr($summary, 0, 100));
    header("Location: dashboard.php?status_updated=1");
    exit;
}

$ref = strtoupper(trim((string) ($_POST["ref"] ?? $_GET["ref"] ?? "")));
$statusFilter = strtolower(trim((string) ($_GET["status"] ?? "all")));
if (!in_array($statusFilter, ["all", "pending", "approved", "rejected"], true)) {
    $statusFilter = "all";
}
function dash_url(string $status, int $page = 1): string {
    $q = [];
    if ($status !== "all") { $q[] = "status=" . rawurlencode($status); }
    if ($page > 1) { $q[] = "page=" . $page; }
    return "dashboard.php" . ($q ? "?" . implode("&", $q) : "");
}
function dash_pager(int $page, int $totalPages, int $total, string $status): string {
    if ($total === 0) { return ""; }
    $count = $total . " request" . ($total === 1 ? "" : "s");
    $info = '<div class="pager-info">' . ($totalPages > 1 ? "Page " . $page . " of " . $totalPages . " &middot; " : "") . $count . '</div>';
    if ($totalPages <= 1) { return '<nav class="pager">' . $info . '</nav>'; }
    $btn = function (int $n, string $label) use ($status): string {
        return '<a class="pager-btn" href="' . h(dash_url($status, $n)) . '">' . $label . '</a>';
    };
    $out = '<nav class="pager" aria-label="Pages">' . $info . '<div class="pager-row">';
    $out .= $page > 1 ? $btn($page - 1, "&larr; Prev") : '<span class="pager-btn disabled">&larr; Prev</span>';
    $nums = [1, $totalPages];
    for ($i = $page - 2; $i <= $page + 2; $i++) {
        if ($i >= 1 && $i <= $totalPages) { $nums[] = $i; }
    }
    $nums = array_values(array_unique($nums));
    sort($nums);
    $prev = 0;
    foreach ($nums as $n) {
        if ($n - $prev > 1) { $out .= '<span class="pager-gap">&hellip;</span>'; }
        $out .= $n === $page ? '<span class="pager-btn active">' . $n . '</span>' : $btn($n, (string) $n);
        $prev = $n;
    }
    $out .= $page < $totalPages ? $btn($page + 1, "Next &rarr;") : '<span class="pager-btn disabled">Next &rarr;</span>';
    return $out . '</div></nav>';
}
// Admin-only CSV export of the current list filters (never lookup mode).
if (($_GET["export"] ?? "") === "csv") {
    if ($role !== "admin") {
        http_response_code(403);
        exit("Admins only. / Mga admin lamang.");
    }
    if ($ref !== "") {
        header("Location: " . dash_url($statusFilter));
        exit;
    }
    require_once __DIR__ . "/../config/export.php";
    $where = ["document_type = ?"];
    $params = [clearance_document_type()];
    if ($statusFilter !== "all") { $where[] = "status = ?"; $params[] = $statusFilter; }
    $whereSql = " WHERE " . implode(" AND ", $where);
    try {
        $stmt = $pdo->prepare("SELECT * FROM requests" . $whereSql . " ORDER BY id DESC LIMIT 5000");
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log("Request export failed: " . $e->getMessage());
        http_response_code(500);
        exit("Could not export requests right now.");
    }
    log_action($pdo, "exported requests CSV (" . count($rows) . " rows)");
    csv_send_headers("requests-" . date("Ymd-His") . ".csv");
    $out = fopen("php://output", "w");
    csv_write_row($out, [
        "request_number", "created_at", "last_name", "first_name", "middle_name",
        "document_type", "purpose", "details", "sex", "birthdate", "address",
        "status", "remarks", "processed_by", "processed_at",
    ]);
    foreach ($rows as $row) {
        csv_write_row($out, [
            $row["request_number"] ?? "",
            $row["created_at"] ?? "",
            $row["last_name"] ?? "",
            $row["first_name"] ?? "",
            $row["middle_name"] ?? "",
            clearance_title(),
            $row["purpose"] ?? "",
            $row["details"] ?? "",
            $row["sex"] ?? "",
            $row["birthdate"] ?? "",
            $row["address"] ?? "",
            $row["status"] ?? "",
            $row["remarks"] ?? "",
            $row["processed_by"] ?? "",
            $row["processed_at"] ?? "",
        ]);
    }
    fclose($out);
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $action = (string) ($_POST["action"] ?? "");

    if ($action === "logout") {
        log_action($pdo, "logout");
        auth_destroy_session();
        header("Location: login.php");
        exit;
    }

    if ($action === "revoke_qr") {
        if ($role !== "admin") {
            http_response_code(403);
            exit("Admins only.");
        }

        $requestId = (int) ($_POST["id"] ?? 0);
        $reason = trim((string) ($_POST["revoke_reason"] ?? ""));
        if ($reason === "") {
            $error = "A reason is required to revoke a QR code. / Kailangan ng dahilan upang bawiin ang QR code.";
        } elseif (mb_strlen($reason) > 255) {
            $error = "Revocation reason must be 255 characters or fewer. / Hindi dapat lumampas sa 255 character ang dahilan.";
        } elseif (!verification_columns_ready($pdo)) {
            $error = "QR verification is not enabled until the database upgrade is applied. / Hindi gagana ang QR verification hangga't hindi nailalapat ang database upgrade.";
        } else {
            try {
                $stmt = $pdo->prepare(
                    "SELECT request_number, verification_code, verification_revoked_at
                     FROM requests
                     WHERE id = ? AND status = 'approved' AND document_type = ?
                     LIMIT 1"
                );
                $stmt->execute([$requestId, clearance_document_type()]);
                $request = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$request || !verification_code_is_valid((string) ($request["verification_code"] ?? ""))) {
                    $error = "Only approved requests with a verification QR can be revoked. / QR verification lang ng mga aprubadong kahilingan ang maaaring bawiin.";
                } elseif (trim((string) ($request["verification_revoked_at"] ?? "")) !== "") {
                    $error = "This QR code is already revoked. / Nabawi na ang QR code na ito.";
                } else {
                    $update = $pdo->prepare(
                        "UPDATE requests
                         SET verification_revoked_at = NOW(), verification_revoked_reason = ?
                         WHERE id = ? AND status = 'approved' AND document_type = ?
                           AND verification_code = ? AND verification_revoked_at IS NULL"
                    );
                    $update->execute([
                        $reason,
                        $requestId,
                        clearance_document_type(),
                        (string) $request["verification_code"],
                    ]);
                    if ($update->rowCount() !== 1) {
                        $error = "The QR code could not be revoked. Reload the request and try again. / Hindi mabawi ang QR code. I-reload ang kahilingan at subukan muli.";
                    } else {
                        $revokedRef = (string) ($request["request_number"] ?? "");
                        log_action($pdo, "revoked QR code", $revokedRef);
                        header("Location: dashboard.php?ref=" . rawurlencode($revokedRef));
                        exit;
                    }
                }
            } catch (Throwable $e) {
                error_log("QR revoke failed: " . $e->getMessage());
                $error = "Could not revoke the QR code. Please try again. / Hindi mabawi ang QR code. Pakisubukan muli.";
            }
        }
    }

    $statuses = ["approve" => "approved", "reject" => "rejected"];

    if (isset($statuses[$action]) && $error === "") {
        $remarks = trim((string) ($_POST["remarks"] ?? ""));
        $templateMessage = clearance_rejection_message((string) ($_POST["rejection_template"] ?? ""));
        if ($action === "approve" && $templateMessage !== null && $remarks === $templateMessage) {
            $remarks = "";
        }
        if ($action === "reject" && $remarks === "") {
            $remarks = $templateMessage ?? "";
        }
        if (mb_strlen($remarks) > 255) {
            $error = "Remarks must be 255 characters or fewer.";
        } else {
            try {
                if ($hasRemarks) {
                    $stmt = $pdo->prepare(
                        "UPDATE requests SET status = ?, remarks = ?, processed_by = ?, processed_at = NOW()
                         WHERE id = ? AND status = 'pending' AND document_type = ?"
                    );
                    $stmt->execute([
                        $statuses[$action],
                        $remarks,
                        (string) ($_SESSION["username"] ?? ""),
                        (int) ($_POST["id"] ?? 0),
                        clearance_document_type(),
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE requests SET status = ? WHERE id = ? AND status = 'pending' AND document_type = ?"
                    );
                    $stmt->execute([$statuses[$action], (int) ($_POST["id"] ?? 0), clearance_document_type()]);
                }
                if ($stmt->rowCount() > 0) {
                    if ($statuses[$action] === "approved") {
                        verification_ensure_for_request($pdo, (int) ($_POST["id"] ?? 0));
                    }
                    log_action($pdo, $statuses[$action], $ref);
                }
                $query = "ref=" . rawurlencode($ref);
                if ($statusFilter !== "all") {
                    $query .= "&status=" . rawurlencode($statusFilter);
                }
                header("Location: dashboard.php?" . $query);
                exit;
            } catch (PDOException $e) {
                error_log("Dashboard status update failed: " . $e->getMessage());
                $error = "Could not update request status. Please try again.";
            }
        }
    }
}

$perPage = 20;
$page = max(1, (int) ($_GET["page"] ?? 1));
$total = 0;
$totalPages = 1;
if ($ref !== "") {
    $stmt = $pdo->prepare("SELECT * FROM requests WHERE request_number = ? AND document_type = ?");
    $stmt->execute([$ref, clearance_document_type()]);
    $requests = $stmt->fetchAll();
} else {
    $where = ["document_type = ?"];
    $params = [clearance_document_type()];
    if ($statusFilter !== "all") { $where[] = "status = ?"; $params[] = $statusFilter; }
    $whereSql = " WHERE " . implode(" AND ", $where);
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM requests" . $whereSql);
    $cnt->execute($params);
    $total = (int) $cnt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;
    $sql = "SELECT * FROM requests" . $whereSql . " ORDER BY id DESC LIMIT " . $perPage . " OFFSET " . $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $requests = $stmt->fetchAll();
}

$token = h(csrf_token());

page_top($ref === "" ? "Requests" : "Request");

$roleBadgeClass = $role === "admin" ? "badge-pending" : "badge-approved";
echo '<div class="session-bar session-top">
  <div class="session-meta">
    <span>Signed in as <strong>' . h($_SESSION["username"]) . '</strong></span>
    <span class="badge ' . $roleBadgeClass . '">' . h($role) . '</span>
  </div>
  <div class="session-actions">
    <a class="nav-btn" href="account.php">My Account</a>
    <form method="post">
      <input type="hidden" name="token" value="' . $token . '">
      <button name="action" value="logout" class="btn-logout">Log out</button>
    </form>
  </div>
</div>';

?>
<?php
$office_state = get_office_status($pdo);
$cur_status = $office_state["status"] ?? "open";
$cur_note = $office_state["note"] ?? "";
$cur_by = $office_state["updated_by"] ?? "";
$cur_at = $office_state["updated_at"] ?? "";
?>
<section class="card" aria-label="Office Availability" style="margin-bottom: 16px;">
  <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
    <div>
      <h3 style="margin:0;">Barangay Office Availability</h3>
      <p style="margin:4px 0 0; font-size:0.9rem; opacity:0.8;">
        Current: <strong><?= htmlspecialchars(strtoupper($cur_status), ENT_QUOTES, "UTF-8") ?></strong>
        <?php if ($cur_at !== ""): ?>
          · Updated <?= htmlspecialchars($cur_at, ENT_QUOTES, "UTF-8") ?>
          <?php if ($cur_by !== ""): ?>by <?= htmlspecialchars($cur_by, ENT_QUOTES, "UTF-8") ?><?php endif; ?>
        <?php endif; ?>
      </p>
      <?php if ($cur_note !== ""): ?>
        <p style="margin:4px 0 0; font-size:0.9rem;">Note shown to residents: <em><?= htmlspecialchars($cur_note, ENT_QUOTES, "UTF-8") ?></em></p>
      <?php endif; ?>
    </div>
    <?php if (isset($_GET["status_updated"]) && $_GET["status_updated"] === "1"): ?>
      <span style="font-size:0.88rem; padding:4px 10px; border-radius:999px; background:#e6f4ea; color:#137333;">
        Status updated
      </span>
    <?php endif; ?>
  </div>
  <form method="POST" style="display:grid; gap:10px;">
    <input type="hidden" name="token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, "UTF-8") ?>">
    <input type="hidden" name="action" value="update_office_status">
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:10px;">
      <label style="display:grid; gap:4px; font-size:0.9rem;">
        Status
        <select id="office_status" name="office_status" style="padding:8px 10px; border-radius:10px; border:1px solid #d0d7de;">
          <option value="open" <?= $cur_status === "open" ? "selected" : "" ?>>Open (Normal Operations)</option>
          <option value="limited" <?= $cur_status === "limited" ? "selected" : "" ?>>Limited / Field Duty</option>
          <option value="closed" <?= $cur_status === "closed" ? "selected" : "" ?>>Closed</option>
        </select>
      </label>
      <label style="display:grid; gap:4px; font-size:0.9rem;">
        Office Note / Hours
        <input type="text" id="office_note" name="office_note" maxlength="180" value="<?= h($cur_note) ?>" placeholder="e.g., Open 8AM–5PM or Field duty until 1PM" style="padding:8px 10px; border-radius:10px; border:1px solid #d0d7de;">
      </label>
    </div>
    <div>
      <button type="submit" style="padding:9px 14px; border-radius:10px; border:0; cursor:pointer; font-weight:600;">
        Save Office Availability
      </button>
    </div>
  </form>
</section>
<script>
// office_note_v2
(() => {
  const sel = document.getElementById("office_status");
  const note = document.getElementById("office_note");
  if (!sel || !note) return;
  const defaults = {
    open: "Office is currently accepting requests.",
    limited: "Limited service today (field duty). You can still submit a request and claim it later.",
    closed: "Office is currently closed, but you can still submit a request. Please come again tomorrow."
  };
  const hint = () => { note.placeholder = defaults[sel.value] || ""; };
  hint();
  sel.addEventListener("change", () => { note.value = ""; hint(); });
  if (note.form) {
    note.form.addEventListener("submit", e => {
      const t = note.value;
      const closedBad = sel.value === "closed" && /\b(accepting|open)\b/i.test(t);
      const openBad = sel.value === "open" && /\bclosed?\b/i.test(t);
      if ((closedBad || openBad) &&
          !confirm("The status is " + sel.value.toUpperCase() + " but the note says: \"" + t + "\". Save anyway?")) {
        e.preventDefault();
      }
    });
  }
})();
</script>

<?php
echo '<style>
  .toolbar-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
  }
  .filter-pills {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
  }
  .filter-pill {
    padding: 6px 12px;
    border-radius: 999px;
    border: 1px solid var(--line);
    background: var(--card);
    color: var(--label);
    text-decoration: none;
    font-size: 0.8rem;
    font-weight: 600;
    white-space: nowrap;
  }
  .filter-pill:hover { border-color: var(--accent); color: var(--accent); }
  .filter-pill.active {
    background: var(--accent);
    color: var(--on);
    border-color: var(--accent);
  }
  .req-grid { display: grid; grid-template-columns: 1fr; gap: 14px; }
  @media (min-width: 720px) {
    .req-grid.multi { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  .req-card {
    background: var(--card);
    border: 1px solid var(--line-soft);
    border-radius: 12px;
    padding: 18px 20px;
    box-shadow: var(--shadow);
  }
  .req-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 8px;
  }
  .req-num {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.88rem;
    font-weight: 700;
    color: var(--accent);
    white-space: nowrap;
  }
  .badge {
    display: inline-block;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    white-space: nowrap;
    flex-shrink: 0;
  }
  .badge-pending { background: rgba(198,138,18,0.14); color: var(--gold); border: 1px solid rgba(198,138,18,0.35); }
  .badge-approved { background: rgba(22,163,74,0.14); color: #15803d; border: 1px solid rgba(22,163,74,0.35); }
  .badge-rejected { background: var(--bad-bg); color: var(--bad); border: 1px solid var(--bad-line); }
  .req-doc { font-size: 0.74rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; color: var(--gold); margin-bottom: 4px; }
  .req-name { font-weight: 700; font-size: 1rem; margin-bottom: 3px; overflow-wrap: anywhere; }
  .req-meta { font-size: 0.86rem; color: var(--label); line-height: 1.45; overflow-wrap: anywhere; }
  .req-remarks { margin-top: 8px; padding: 8px 10px; border-radius: 8px; background: var(--surface-soft); border: 1px solid var(--line-soft); font-size: 0.86rem; overflow-wrap: anywhere; }
  .req-remark-field { display:block; width:100%; padding:9px 11px; border:1px solid var(--line); border-radius:8px; font:inherit; font-size:0.88rem; }
  textarea.req-remark-field { min-height:84px; resize:vertical; }
  .actions { display: flex; gap: 10px; margin-top: 14px; }
  @media (max-width: 520px) {
    .actions { flex-direction: column; }
  }
  .actions button { flex: 1; }
  .reject { background: var(--bad); color: #fff; }
  .reject:hover { background: #991b1b; }
  .btn-scan { background: var(--surface-soft); color: var(--accent); border: 1px solid var(--line); }
  .btn-scan:hover { background: var(--card); border-color: var(--accent); }
  .btn-outline {
    display: inline-block;
    margin-top: 12px;
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid var(--line);
    color: var(--accent);
    text-decoration: none;
    font-size: 0.86rem;
    font-weight: 600;
  }
  .btn-outline:hover { border-color: var(--accent); background: var(--surface-soft); }
  .session-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 20px;
    padding: 14px 18px;
    background: var(--card);
    border: 1px solid var(--line-soft);
    border-radius: 12px;
    box-shadow: var(--shadow);
  }
  .session-meta {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.88rem;
    color: var(--label);
  }
  .btn-logout {
    background: var(--card);
    color: var(--label);
    border: 1px solid var(--line);
  }
  .btn-logout:hover { border-color: var(--bad); color: var(--bad); background: var(--bad-bg); }
  .empty { text-align: center; color: var(--label); padding: 12px 0; margin: 0; }
  #reader { margin-top: 12px; border-radius: 10px; overflow: hidden; }
  .session-top { position: sticky; top: 0; z-index: 50; margin-top: 0; margin-bottom: 14px; padding: 6px 10px; flex-wrap: nowrap; gap: 8px; }
  .session-top .session-meta { font-size: 0.78rem; gap: 6px; min-width: 0; }
  .session-top .badge { font-size: 0.62rem; padding: 2px 8px; }
  .session-actions {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 6px;
    flex: 0 0 auto;
    width: 6.9rem;
    margin-left: auto;
  }
  .session-actions form { margin: 0; }
  .session-actions .nav-btn,
  .session-actions .btn-logout {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    min-height: 0;
    padding: 6px 10px;
    font-size: 0.8rem;
    line-height: 1.2;
    white-space: nowrap;
    text-align: center;
    box-sizing: border-box;
  }
  @media (max-width: 360px) {
    .session-top { padding: 6px 8px; gap: 6px; }
    .session-top .session-meta { font-size: 0.74rem; }
    .session-actions { width: 6.4rem; gap: 5px; }
    .session-actions .nav-btn,
    .session-actions .btn-logout { padding: 6px 6px; font-size: 0.76rem; }
  }
  .pager { margin: 14px 0; text-align: center; }
  .pager-info { font-size: 0.85rem; color: var(--label); margin-bottom: 8px; }
  .pager-row { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; }
  .pager-btn { display: inline-block; padding: 8px 12px; min-width: 40px; border-radius: 10px; border: 1px solid var(--line); background: var(--card); color: var(--label); text-decoration: none; font-weight: 600; font-size: 0.85rem; box-sizing: border-box; }
  a.pager-btn:hover { border-color: var(--accent); color: var(--accent); }
  .pager-btn.active { background: var(--accent); color: var(--on); border-color: var(--accent); }
  .pager-btn.disabled { opacity: 0.4; }
  .pager-gap { padding: 8px 2px; color: var(--label); }
</style>';

if ($error !== "") {
    echo '<p class="error">' . h($error) . '</p>';
}

if ($ref === "") {
    echo '<div class="toolbar-row">';
    echo '<div class="filter-pills">';
    foreach (["all" => "All", "pending" => "Pending", "approved" => "Approved", "rejected" => "Rejected"] as $key => $label) {
        $activeClass = $statusFilter === $key ? "filter-pill active" : "filter-pill";
        $href = dash_url($key);
        echo '<a class="' . $activeClass . '" href="' . $href . '">' . h($label) . '</a>';
    }
    echo '</div>';
    if ($role === "admin") {
        echo '<div class="filter-pills">';
        echo '<a class="nav-btn" href="admin.php">Staff &amp; Settings</a>';
        $exportUrl = dash_url($statusFilter);
        $exportUrl .= (strpos($exportUrl, "?") === false ? "?" : "&") . "export=csv";
        echo '<a class="nav-btn" href="' . h($exportUrl) . '" onclick="return confirm(\'Export contains resident personal data. Store it securely and delete when no longer needed. Continue?\')">Export CSV</a>';
        echo '</div>';
    }
    echo '</div>';

    echo '<section class="group-card">
      <h2 class="group-title">Lookup Request</h2>
      <div class="grid-2">
        <div>
          <span class="field-label">Claim Stub QR Code</span>
          <button type="button" id="scan" class="btn-scan" style="width:100%;">Scan QR code</button>
          <span class="hint">Requires HTTPS and camera permission.</span>
          <div id="reader"></div>
        </div>
        <form method="get">
          <label>
            <span class="field-label">Or enter request number</span>
            <input name="ref" placeholder="CLR-20261220-AB12CD" required>
          </label>
          <div class="actions-row">
            <button>Find request</button>
          </div>
        </form>
      </div>
    </section>';
} else {
    echo '<div class="toolbar-row"><a class="nav-btn" href="dashboard.php">&larr; Back to all requests</a></div>';
}

echo '<section class="group-card">';
$heading = $ref !== ""
    ? "Matching Request"
    : ($statusFilter === "all" ? "Barangay Clearance Requests" : ucfirst($statusFilter) . " Barangay Clearance Requests");
echo '<h2 class="group-title">' . h($heading) . '</h2>';
$pagerHtml = $ref === "" ? dash_pager($page, $totalPages, $total, $statusFilter) : "";
echo $pagerHtml;

if (!$requests) {
    echo $ref === "" ? '<p class="empty">No matching requests found.</p>' : '<p class="empty">No request has that number.</p>';
} else {
    $gridClass = ($ref === "" && count($requests) > 1) ? "req-grid multi" : "req-grid";
    echo '<div class="' . $gridClass . '">';
    foreach ($requests as $r) {
        $name = implode(" ", array_filter([$r["first_name"], preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', trim((string) $r["middle_name"])) ? "" : $r["middle_name"], $r["last_name"]]));
        $status = strtolower((string) ($r["status"] ?? "pending"));
        $badgeClass = in_array($status, ["pending", "approved", "rejected"], true) ? "badge-" . $status : "badge-pending";
        $details = trim((string) ($r["details"] ?? ""));
        $purposeLine = trim((string) ($r["purpose"] ?? "")) . ($details !== "" ? " — " . $details : "");
        $docLabel = clearance_title();
        $bits = [];
        $sexText = trim((string) ($r["sex"] ?? ""));
        if ($sexText !== "") { $bits[] = $sexText; }
        if (!empty($r["birthdate"]) && $r["birthdate"] !== "0000-00-00") {
            $bdObj = new DateTime($r["birthdate"]);
            $bits[] = "Born " . $bdObj->format("M j, Y") . " (" . $bdObj->diff(new DateTime("today"))->y . " yrs)";
        }
        $personLine = $bits ? '<br>' . h(implode(" · ", $bits)) : "";

        echo '<article class="req-card">
            <div class="req-head">
                <strong class="req-num">' . h($r["request_number"]) . '</strong>
                <span class="badge ' . $badgeClass . '">' . h($status) . '</span>
            </div>
            <div class="req-doc">' . h($docLabel) . '</div>
            <div class="req-name">' . h($name) . '</div>
            <div class="req-meta">' . h($r["address"]) . $personLine . '<br>Purpose: ' . h($purposeLine) . '</div>';

        $remarks = trim((string) ($r["remarks"] ?? ""));
        $processedBy = trim((string) ($r["processed_by"] ?? ""));
        $processedAt = trim((string) ($r["processed_at"] ?? ""));
        if ($remarks !== "") {
            echo '<div class="req-remarks"><strong>Remarks:</strong> ' . h($remarks) . '</div>';
        }
        if ($status !== "pending" && ($processedBy !== "" || $processedAt !== "")) {
            $processedBits = [];
            if ($processedBy !== "") { $processedBits[] = "by " . $processedBy; }
            if ($processedAt !== "") { $processedBits[] = $processedAt; }
            echo '<div class="req-meta" style="margin-top:5px; font-size:0.78rem;">Processed ' . h(implode(" · ", $processedBits)) . '</div>';
        }

        if ($ref !== "" && $status === "pending") {
            echo '<form method="post" style="margin-top:14px;">
                <input type="hidden" name="token" value="' . $token . '">
                <input type="hidden" name="id" value="' . (int) $r["id"] . '">
                <input type="hidden" name="ref" value="' . h($ref) . '">
                <label style="display:block; margin-bottom:9px;">
                  <span class="field-label">Rejection template (English / Filipino)</span>
                  <select name="rejection_template" class="req-remark-field" aria-describedby="rejection-template-hint">
                    <option value="">Choose a reason (optional)</option>';
            foreach (clearance_rejection_templates() as $code => $template) {
                echo '<option value="' . h($code) . '" data-message="' . h($template["message"]) . '">' . h($template["label"]) . '</option>';
            }
            echo '</select>
                  <span class="hint" id="rejection-template-hint">Selecting a template fills the remarks box; you can edit it or enter custom text.</span>
                </label>
                <label style="display:block; margin-bottom:9px;">
                  <span class="field-label">Remark for resident (optional; editable)</span>
                  <textarea name="remarks" maxlength="255" class="req-remark-field" placeholder="Choose a template above or enter a custom remark."></textarea>
                </label>
                <div class="actions" style="margin-top:0;">
                  <button name="action" value="approve" onclick="return confirm(\'Approve this request?\')">Approve</button>
                  <button name="action" value="reject" class="reject" onclick="return confirm(\'Reject this request?\')">Reject</button>
                </div>
            </form>';
        }

        if ($status === "approved") {
            $qrRevoked = verification_columns_ready($pdo) && verification_is_revoked($r);
            if ($qrRevoked) {
                echo '<span class="btn-outline" aria-disabled="true">Revoked / Binawi</span>';
            } else {
                echo '<a class="btn-outline" href="certificate.php?id=' . (int) $r["id"] . '">Print certificate</a>';
            }
            if ($role === "admin") {
                if (!verification_columns_ready($pdo)) {
                    echo '<p class="hint">QR verification is unavailable until the database upgrade is applied. / Hindi magagamit ang QR verification hangga\'t hindi nailalapat ang database upgrade.</p>';
                } elseif (verification_code_is_valid((string) ($r["verification_code"] ?? ""))) {
                    if ($qrRevoked) {
                        $revokedAt = trim((string) ($r["verification_revoked_at"] ?? ""));
                        echo '<div class="req-remarks"><strong>QR revoked / Nabawi ang QR:</strong> ' . h($revokedAt)
                            . ' — ' . h((string) ($r["verification_revoked_reason"] ?? "")) . '</div>';
                    } else {
                        echo '<details style="margin-top:10px;">
                          <summary style="cursor:pointer;font-size:0.82rem;font-weight:700;color:var(--bad);">Revoke verification QR / Bawiin ang QR</summary>
                          <form method="post" style="margin-top:8px;" onsubmit="return confirm(\'Revoke this certificate QR code? / Bawiin ang QR code ng sertipikong ito?\')">
                            <input type="hidden" name="token" value="' . $token . '">
                            <input type="hidden" name="action" value="revoke_qr">
                            <input type="hidden" name="id" value="' . (int) $r["id"] . '">
                            <label style="display:block; margin-bottom:6px;">
                              <span class="field-label">Reason for revoking / Dahilan ng pagbawi</span>
                              <input type="text" name="revoke_reason" maxlength="255" required class="req-remark-field" placeholder="Reason (max 255 characters) / Dahilan (hanggang 255 character)">
                            </label>
                            <button class="reject" style="padding:7px 12px;border-radius:8px;border:0;font-weight:700;cursor:pointer;">Revoke QR / Bawiin ang QR</button>
                          </form>
                        </details>';
                    }
                }
            }
        }

        echo '</article>';
    }
    echo '</div>';
}
echo $pagerHtml;
echo '</section>';


if ($ref === "") {
?>
<script src="../assets/vendor/html5-qrcode.min.js"></script>
<script>
  const button = document.getElementById("scan");

  button.onclick = () => {
    if (!window.Html5Qrcode) {
      alert("The scanner did not load. Check your internet connection or enter the request number manually.");
      return;
    }
    button.disabled = true;
    let done = false;

    new Html5Qrcode("reader").start(
      { facingMode: "environment" },
      { fps: 10, qrbox: 220 },
      text => {
        if (done) return;
        done = true;
        location.href = "dashboard.php?ref=" + encodeURIComponent(text.trim());
      }
    ).catch(() => {
      button.disabled = false;
      alert("Could not open the camera. Use https://, allow camera access, or search by request number.");
    });
  };
</script>
<script id="new-req">
(() => {
  let known = null, active = Date.now();
  ["click","keydown","touchstart","scroll"].forEach(t => addEventListener(t, () => active = Date.now(), {passive:true}));
  async function check() {
    if (document.hidden || Date.now() - active > 600000) return;
    if (Number(new URLSearchParams(location.search).get("page") || 1) > 1) return;
    try {
      const res = await fetch(location.href, {cache:"no-store"});
      const doc = new DOMParser().parseFromString(await res.text(), "text/html");
      const refs = doc.body.textContent.match(/CLR-[0-9]{8}-[A-Z0-9]{6}/g) || [];
      if (!known) { known = new Set(refs); return; }
      if (refs.some(r => !known.has(r)) && !document.getElementById("new-banner")) {
        const b = document.createElement("button");
        b.id = "new-banner";
        b.type = "button";
        b.textContent = "New request, tap to refresh";
        b.style.cssText = "position:fixed;left:16px;right:16px;bottom:16px;z-index:999;padding:14px;border:0;border-radius:12px;background:#156936;color:#fff;font-weight:700";
        b.onclick = () => location.href = location.pathname + location.search;
        document.body.appendChild(b);
      }
    } catch (e) {}
  }
  check();
  setInterval(check, 30000);
})();
</script>
<?php
}
?>
<script>
document.querySelectorAll('select[name="rejection_template"]').forEach((select) => {
  const form = select.form;
  const remarks = form.querySelector('textarea[name="remarks"]');
  if (!remarks) return;

  select.addEventListener("change", () => {
    const option = select.selectedOptions[0];
    if (!option || !option.value) return;
    remarks.value = option.dataset.message || "";
    remarks.dataset.templateFilled = "true";
  });

  remarks.addEventListener("input", () => {
    remarks.dataset.templateFilled = "false";
  });

  form.addEventListener("submit", (event) => {
    if (event.submitter?.value === "approve" && remarks.dataset.templateFilled === "true") {
      remarks.value = "";
    }
  });
});
</script>
<?php
page_bottom();
