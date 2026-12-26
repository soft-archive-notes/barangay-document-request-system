<?php
// Admin-only database upgrade page.
//
// Applies the additive schema changes listed in docs/MIGRATION.md without
// needing phpMyAdmin. Every step is checked before it runs, so the page is
// safe to open and submit more than once: already-applied changes are skipped.
// Nothing is ever dropped, renamed, or truncated.
require __DIR__ . "/auth.php";

enforce_session_timeout($pdo);

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Admins only.");
}

/**
 * Additive schema changes the application expects, in dependency order.
 * Keep this list in sync with docs/MIGRATION.md and schema.sql.
 */
function upgrade_steps(): array
{
    return [
        // Account lifecycle (staff).
        ["kind" => "column", "table" => "staff", "name" => "status",
         "label" => "Staff: active / disabled status",
         "sql" => "ALTER TABLE `staff` ADD COLUMN `status` ENUM('active','disabled') NOT NULL DEFAULT 'active'"],
        ["kind" => "column", "table" => "staff", "name" => "session_version",
         "label" => "Staff: session version (revoke sessions)",
         "sql" => "ALTER TABLE `staff` ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 1"],
        ["kind" => "column", "table" => "staff", "name" => "must_change_password",
         "label" => "Staff: forced password change flag",
         "sql" => "ALTER TABLE `staff` ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0"],
        ["kind" => "column", "table" => "staff", "name" => "last_login_at",
         "label" => "Staff: last login time",
         "sql" => "ALTER TABLE `staff` ADD COLUMN `last_login_at` DATETIME DEFAULT NULL"],
        ["kind" => "column", "table" => "staff", "name" => "password_changed_at",
         "label" => "Staff: password changed time",
         "sql" => "ALTER TABLE `staff` ADD COLUMN `password_changed_at` DATETIME DEFAULT NULL"],

        // Request processing metadata.
        ["kind" => "column", "table" => "requests", "name" => "remarks",
         "label" => "Requests: staff remarks",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `remarks` VARCHAR(255) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "processed_by",
         "label" => "Requests: processed by",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `processed_by` VARCHAR(50) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "processed_at",
         "label" => "Requests: processed time",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `processed_at` DATETIME DEFAULT NULL"],

        // Privacy consent (RA 10173).
        ["kind" => "column", "table" => "requests", "name" => "consent_given_at",
         "label" => "Requests: consent timestamp",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `consent_given_at` DATETIME DEFAULT NULL"],
        ["kind" => "column", "table" => "requests", "name" => "privacy_notice_version",
         "label" => "Requests: privacy notice version",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `privacy_notice_version` VARCHAR(20) NOT NULL DEFAULT ''"],

        // Request source (online vs walk-in) for the impact report.
        ["kind" => "column", "table" => "requests", "name" => "source",
         "label" => "Requests: online / walk-in source",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `source` VARCHAR(20) NOT NULL DEFAULT 'online'"],

        // Parent/guardian details for minor applicants (under 18).
        ["kind" => "column", "table" => "requests", "name" => "guardian_name",
         "label" => "Requests: parent/guardian name (minors)",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `guardian_name` VARCHAR(100) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "guardian_relationship",
         "label" => "Requests: parent/guardian relationship (minors)",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `guardian_relationship` VARCHAR(50) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "guardian_contact",
         "label" => "Requests: parent/guardian contact number (minors)",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `guardian_contact` VARCHAR(50) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "guardian_consent_at",
         "label" => "Requests: parent/guardian consent timestamp (minors)",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `guardian_consent_at` DATETIME DEFAULT NULL"],

        // Digital certificate verification.
        ["kind" => "column", "table" => "requests", "name" => "verification_code",
         "label" => "Requests: QR verification code",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `verification_code` CHAR(64) DEFAULT NULL"],
        ["kind" => "column", "table" => "requests", "name" => "captain_signatory",
         "label" => "Requests: signatory snapshot",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `captain_signatory` VARCHAR(120) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "captain_signature_file",
         "label" => "Requests: signature file snapshot",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `captain_signature_file` VARCHAR(120) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "cert_document_hash",
         "label" => "Requests: certificate fingerprint",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `cert_document_hash` CHAR(64) DEFAULT NULL"],
        ["kind" => "column", "table" => "requests", "name" => "verification_expires_at",
         "label" => "Requests: QR verification expiry date",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `verification_expires_at` DATE DEFAULT NULL"],
        ["kind" => "column", "table" => "requests", "name" => "verification_revoked_at",
         "label" => "Requests: QR revocation time",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `verification_revoked_at` DATETIME DEFAULT NULL"],
        ["kind" => "column", "table" => "requests", "name" => "verification_revoked_reason",
         "label" => "Requests: QR revocation reason",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `verification_revoked_reason` VARCHAR(255) NOT NULL DEFAULT ''"],
        ["kind" => "index", "table" => "requests", "name" => "uq_requests_verification",
         "label" => "Requests: unique index on verification code",
         "sql" => "ALTER TABLE `requests` ADD UNIQUE KEY `uq_requests_verification` (`verification_code`)"],

        // Fees, exemptions, OR numbers, and release tracking.
        ["kind" => "column", "table" => "requests", "name" => "fee_amount",
         "label" => "Requests: assessed fee amount",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `fee_amount` DECIMAL(10,2) DEFAULT NULL"],
        ["kind" => "column", "table" => "requests", "name" => "fee_exempt",
         "label" => "Requests: fee waived / exempt flag",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `fee_exempt` TINYINT(1) NOT NULL DEFAULT 0"],
        ["kind" => "column", "table" => "requests", "name" => "exemption_code",
         "label" => "Requests: exemption reason code",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `exemption_code` VARCHAR(40) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "or_number",
         "label" => "Requests: official receipt (OR) number",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `or_number` VARCHAR(40) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "requests", "name" => "released_at",
         "label" => "Requests: release time",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `released_at` DATETIME DEFAULT NULL"],
        ["kind" => "column", "table" => "requests", "name" => "released_by",
         "label" => "Requests: released by",
         "sql" => "ALTER TABLE `requests` ADD COLUMN `released_by` VARCHAR(50) NOT NULL DEFAULT ''"],
        ["kind" => "index", "table" => "requests", "name" => "idx_requests_or_number",
         "label" => "Requests: index on OR number",
         "sql" => "ALTER TABLE `requests` ADD KEY `idx_requests_or_number` (`or_number`)"],

        // Tamper-evident activity log chain.
        ["kind" => "column", "table" => "logs", "name" => "prev_hash",
         "label" => "Logs: previous entry hash",
         "sql" => "ALTER TABLE `logs` ADD COLUMN `prev_hash` CHAR(64) NOT NULL DEFAULT ''"],
        ["kind" => "column", "table" => "logs", "name" => "entry_hash",
         "label" => "Logs: entry hash",
         "sql" => "ALTER TABLE `logs` ADD COLUMN `entry_hash` CHAR(64) NOT NULL DEFAULT ''"],

        // Tables.
        ["kind" => "table", "table" => "barangay_settings", "name" => "barangay_settings",
         "label" => "Table: barangay settings",
         "sql" => "CREATE TABLE IF NOT EXISTS `barangay_settings` (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(60) NOT NULL,
            setting_value TEXT NOT NULL,
            updated_by VARCHAR(50) NOT NULL DEFAULT '',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_settings_key (setting_key)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"],
        ["kind" => "table", "table" => "certificate_edits", "name" => "certificate_edits",
         "label" => "Table: certificate edit history",
         "sql" => "CREATE TABLE IF NOT EXISTS `certificate_edits` (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            request_id INT UNSIGNED NOT NULL,
            edited_by VARCHAR(50) NOT NULL DEFAULT '',
            edited_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            reason VARCHAR(255) NOT NULL DEFAULT '',
            old_values TEXT NOT NULL,
            new_values TEXT NOT NULL,
            old_verification_code CHAR(64) DEFAULT NULL,
            new_verification_code CHAR(64) DEFAULT NULL,
            KEY idx_certificate_edits_request (request_id),
            KEY idx_certificate_edits_edited_at (edited_at)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"],
        ["kind" => "table", "table" => "office_status", "name" => "office_status",
         "label" => "Table: office open / closed status",
         "sql" => "CREATE TABLE IF NOT EXISTS `office_status` (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            note VARCHAR(255) NOT NULL DEFAULT '',
            updated_by VARCHAR(50) NOT NULL DEFAULT '',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"],
        ["kind" => "table", "table" => "logs", "name" => "logs",
         "label" => "Table: staff activity log",
         "sql" => "CREATE TABLE IF NOT EXISTS `logs` (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            staff_id INT UNSIGNED NOT NULL,
            username VARCHAR(50) NOT NULL,
            action VARCHAR(100) NOT NULL,
            request_number VARCHAR(32) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            prev_hash CHAR(64) NOT NULL DEFAULT '',
            entry_hash CHAR(64) NOT NULL DEFAULT '',
            KEY idx_logs_created (created_at),
            KEY idx_logs_staff (staff_id)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"],
        ["kind" => "table", "table" => "verification_tombstones", "name" => "verification_tombstones",
         "label" => "Table: verification tombstones (minimal QR record after purge)",
         "sql" => "CREATE TABLE IF NOT EXISTS `verification_tombstones` (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code CHAR(64) NOT NULL,
            request_number VARCHAR(32) NOT NULL DEFAULT '',
            document_type VARCHAR(30) NOT NULL DEFAULT '',
            issued_at DATETIME DEFAULT NULL,
            expires_at DATE DEFAULT NULL,
            masked_name VARCHAR(120) NOT NULL DEFAULT '',
            status VARCHAR(20) NOT NULL DEFAULT 'valid',
            revoked_at DATETIME DEFAULT NULL,
            revoked_reason VARCHAR(255) NOT NULL DEFAULT '',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_tombstones_code (code),
            KEY idx_tombstones_issued (issued_at)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"],
        ["kind" => "table", "table" => "rate_limits", "name" => "rate_limits",
         "label" => "Table: request rate limiting",
         "sql" => "CREATE TABLE IF NOT EXISTS `rate_limits` (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            bucket VARCHAR(30) NOT NULL,
            hit_key VARCHAR(40) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY lookup (bucket, hit_key, created_at)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"],
    ];
}

function upgrade_table_exists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("Upgrade table check failed: " . $e->getMessage());
        return false;
    }
}

function upgrade_columns(PDO $pdo, string $table): array
{
    $columns = [];
    try {
        $rows = $pdo->query("SHOW COLUMNS FROM `" . $table . "`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            if (isset($row["Field"])) {
                $columns[] = (string) $row["Field"];
            }
        }
    } catch (Throwable $e) {
        error_log("Upgrade column check failed for " . $table . ": " . $e->getMessage());
    }
    return $columns;
}

function upgrade_index_exists(PDO $pdo, string $table, string $index): bool
{
    try {
        $stmt = $pdo->prepare("SHOW INDEX FROM `" . $table . "` WHERE Key_name = ?");
        $stmt->execute([$index]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("Upgrade index check failed for " . $table . "." . $index . ": " . $e->getMessage());
        return false;
    }
}

/** Returns "ok", "missing", or "blocked" (parent table absent). */
function upgrade_status(PDO $pdo, array $step): string
{
    $table = (string) $step["table"];
    $kind = (string) $step["kind"];

    if ($kind === "table") {
        return upgrade_table_exists($pdo, $table) ? "ok" : "missing";
    }

    if (!upgrade_table_exists($pdo, $table)) {
        return "blocked";
    }

    if ($kind === "index") {
        return upgrade_index_exists($pdo, $table, (string) $step["name"]) ? "ok" : "missing";
    }

    return in_array((string) $step["name"], upgrade_columns($pdo, $table), true) ? "ok" : "missing";
}

$error = "";
$applied = [];
$failed = [];
$ran = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $confirm = strtoupper(trim((string) ($_POST["confirm"] ?? "")));
    if ($confirm !== "UPGRADE") {
        $error = "Type UPGRADE in the confirmation box to run the upgrade.";
    } else {
        $ran = true;
        foreach (upgrade_steps() as $step) {
            if (upgrade_status($pdo, $step) !== "missing") {
                continue;
            }
            try {
                $pdo->exec((string) $step["sql"]);
                $applied[] = (string) $step["label"];
            } catch (PDOException $e) {
                // Duplicate column/key means another session already applied it.
                $code = (string) $e->getCode();
                if ($code === "42S21" || strpos($e->getMessage(), "Duplicate") !== false) {
                    $applied[] = (string) $step["label"] . " (already present)";
                } else {
                    error_log("Database upgrade step failed (" . $step["label"] . "): " . $e->getMessage());
                    $failed[] = (string) $step["label"];
                }
            }
        }
        if ($applied !== []) {
            log_action($pdo, "ran database upgrade (" . count($applied) . " change(s))");
        }
        if ($failed !== []) {
            $error = "Some changes could not be applied. See the failed items below.";
        }
    }
}

$steps = upgrade_steps();
$statuses = [];
$missingCount = 0;
$blockedCount = 0;
foreach ($steps as $step) {
    $status = upgrade_status($pdo, $step);
    $statuses[] = $status;
    if ($status === "missing") {
        $missingCount++;
    } elseif ($status === "blocked") {
        $blockedCount++;
    }
}

page_top("Database Upgrade");
?>
<style>
  .upgrade-banner {
    margin: 0 0 14px;
    padding: 12px 14px;
    border-radius: 8px;
    font-size: 0.88rem;
    line-height: 1.5;
  }
  .upgrade-warn { background: #fff6e0; color: #8a5300; border: 1px solid #f2d18b; }
  .upgrade-ok { background: #e7f6ec; color: #156936; border: 1px solid #b7e0c4; }
  .upgrade-bad { background: var(--bad-bg); color: var(--bad); border: 1px solid var(--bad-line); }
  .upgrade-table { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
  .upgrade-table th, .upgrade-table td {
    text-align: left;
    padding: 8px 6px;
    border-bottom: 1px solid var(--line-soft);
    vertical-align: top;
    overflow-wrap: anywhere;
  }
  .upgrade-table th { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--label); }
  .upgrade-table tr:last-child td { border-bottom: 0; }
  .state { font-weight: 700; white-space: nowrap; }
  .state-ok { color: #156936; }
  .state-missing { color: #8a5300; }
  .state-blocked { color: var(--bad); }
  .upgrade-form { margin-top: 16px; }
  .upgrade-form input[type="text"] { max-width: 220px; }
  .upgrade-list { margin: 6px 0 0; padding-left: 20px; font-size: 0.88rem; line-height: 1.5; }
</style>

<div style="margin-bottom:14px; display:flex; gap:10px; flex-wrap:wrap;">
  <a class="nav-btn" href="dashboard.php">&larr; Back to requests</a>
  <a class="nav-btn" href="admin.php">Staff accounts</a>
  <a class="nav-btn" href="settings.php">Barangay Settings</a>
</div>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

<?php if ($ran && $failed === []): ?>
  <p class="upgrade-banner upgrade-ok">
    Upgrade finished. <?= count($applied) ?> change(s) applied. The schema is now up to date.
  </p>
<?php endif; ?>

<?php if ($applied !== []): ?>
  <section class="group-card">
    <h2>Applied changes</h2>
    <ul class="upgrade-list">
      <?php foreach ($applied as $label): ?><li><?= h($label) ?></li><?php endforeach; ?>
    </ul>
  </section>
<?php endif; ?>

<?php if ($failed !== []): ?>
  <p class="upgrade-banner upgrade-bad">
    Failed: <?= h(implode(", ", $failed)) ?>. Details were written to the server error log.
  </p>
<?php endif; ?>

<?php if ($missingCount === 0 && $blockedCount === 0): ?>
  <p class="upgrade-banner upgrade-ok">
    Everything is applied. You can delete this file from the server, or keep it — it only ever adds
    missing tables, columns, and indexes.
  </p>
<?php else: ?>
  <p class="upgrade-banner upgrade-warn">
    <strong>Back up the database first.</strong> In InfinityFree, open phpMyAdmin and export the
    database to a safe place. This page only adds missing tables, columns, and indexes; it never
    drops or deletes anything. Run it during a quiet period, then test the staff dashboard and one
    certificate QR code.
  </p>
<?php endif; ?>

<section class="group-card">
  <h2>Schema status</h2>
  <p class="hint-text" style="margin:0 0 10px;">
    <?= $missingCount ?> missing, <?= $blockedCount ?> blocked, <?= count($steps) - $missingCount - $blockedCount ?> already applied.
  </p>
  <table class="upgrade-table">
    <thead>
      <tr><th>Change</th><th>Status</th></tr>
    </thead>
    <tbody>
      <?php foreach ($steps as $i => $step): ?>
        <?php $status = $statuses[$i]; ?>
        <tr>
          <td><?= h((string) $step["label"]) ?></td>
          <td class="state state-<?= h($status) ?>">
            <?php if ($status === "ok"): ?>Applied
            <?php elseif ($status === "missing"): ?>Missing
            <?php else: ?>Blocked (table missing)
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php if ($missingCount > 0): ?>
  <section class="group-card">
    <h2>Run the upgrade</h2>
    <p class="hint-text" style="margin:0 0 10px;">
      Type <strong>UPGRADE</strong> to confirm. This runs <?= $missingCount ?> change(s).
    </p>
    <form method="post" class="upgrade-form" autocomplete="off">
      <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
      <label>
        <span class="field-label">Confirmation</span>
        <input type="text" name="confirm" placeholder="UPGRADE" required autocapitalize="characters">
      </label>
      <div class="actions-row">
        <button type="submit">Run database upgrade</button>
      </div>
    </form>
  </section>
<?php endif; ?>

<?php if ($blockedCount > 0): ?>
  <p class="upgrade-banner upgrade-bad">
    Some steps are blocked because the table they belong to does not exist. Import
    <code>schema.sql</code> first for a fresh install, then reload this page.
  </p>
<?php endif; ?>

<?php
page_bottom();
