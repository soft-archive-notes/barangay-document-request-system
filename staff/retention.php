<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/audit.php";

enforce_session_timeout($pdo);
date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}
if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Admins only.");
}


$settings = get_settings($pdo);
$error = "";
$done = "";
$summary = [];

function retention_cutoff(string $daysKey, array $settings): string {
    $days = max(0, min(3650, (int) ($settings[$daysKey] ?? 0)));
    if ($days <= 0) {
        return "";
    }
    return date("Y-m-d H:i:s", strtotime("-" . $days . " days"));
}

function retention_count(PDO $pdo, string $sql, array $params): int {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("Retention count failed: " . $e->getMessage());
        return 0;
    }
}

function retention_delete_chunks(PDO $pdo, string $sql, array $params, int $maxLoops = 40): int {
    $total = 0;
    for ($i = 0; $i < $maxLoops; $i++) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $n = $stmt->rowCount();
        $total += $n;
        if ($n < 500) {
            break;
        }
    }
    return $total;
}

$requestCutoff = retention_cutoff("request_retention_days", $settings);
$logCutoff = retention_cutoff("log_retention_days", $settings);
$tombCutoff = retention_cutoff("verification_retention_days", $settings);
$rateCutoff = date("Y-m-d H:i:s", strtotime("-1 day"));

$counts = [
    "requests" => $requestCutoff !== ""
        ? retention_count($pdo, "SELECT COUNT(*) FROM requests WHERE created_at < ?", [$requestCutoff])
        : 0,
    "requests_verified" => $requestCutoff !== ""
        ? retention_count($pdo, "SELECT COUNT(*) FROM requests WHERE created_at < ? AND verification_code IS NOT NULL AND verification_code <> ''", [$requestCutoff])
        : 0,
    "edits" => $requestCutoff !== ""
        ? retention_count($pdo, "SELECT COUNT(*) FROM certificate_edits WHERE request_id IN (SELECT id FROM requests WHERE created_at < ?)", [$requestCutoff])
        : 0,
    "logs" => $logCutoff !== ""
        ? retention_count($pdo, "SELECT COUNT(*) FROM logs WHERE created_at < ?", [$logCutoff])
        : 0,
    "tombstones" => $tombCutoff !== ""
        ? retention_count($pdo, "SELECT COUNT(*) FROM verification_tombstones WHERE updated_at < ?", [$tombCutoff])
        : 0,
    "rate_limits" => retention_count($pdo, "SELECT COUNT(*) FROM rate_limits WHERE created_at < ?", [$rateCutoff]),
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $confirm = strtoupper(trim((string) ($_POST["confirm"] ?? "")));
    if ($confirm !== "PURGE") {
        $error = "Type PURGE in the confirmation box to run retention cleanup.";
    } elseif ($requestCutoff !== "" && $counts["requests"] > 0 && $counts["requests_verified"] > 0
        && !verification_tombstones_ready($pdo)) {
        $error = "Run Database Upgrade first so verified requests leave a verification tombstone before their details are purged.";
    } else {
        try {
            if ($requestCutoff !== "" && $counts["requests"] > 0) {
                // Keep a minimal verification tombstone for every verified
                // request before its personal data is deleted.
                if (verification_tombstones_ready($pdo)) {
                    $stmt = $pdo->prepare(
                        "SELECT * FROM requests WHERE created_at < ? AND verification_code IS NOT NULL AND verification_code <> ''"
                    );
                    $stmt->execute([$requestCutoff]);
                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $row) {
                        $status = verification_status_from_row($row);
                        verification_tombstone_sync($pdo, $row, $status);
                    }
                }
                $nEdits = 0;
                if (db_table_columns($pdo, "certificate_edits") !== []) {
                    $nEdits = retention_delete_chunks(
                        $pdo,
                        "DELETE FROM certificate_edits WHERE request_id IN (SELECT id FROM requests WHERE created_at < ?) LIMIT 500",
                        [$requestCutoff]
                    );
                }
                $n = retention_delete_chunks($pdo, "DELETE FROM requests WHERE created_at < ? LIMIT 500", [$requestCutoff]);
                $summary[] = $n . " request(s) purged (" . $nEdits . " edit-history row(s) removed; tombstones recorded for verified ones).";
                log_action($pdo, "retention purge: requests=" . $n . " edits=" . $nEdits);
            }
            if ($tombCutoff !== "" && $counts["tombstones"] > 0) {
                $n = retention_delete_chunks($pdo, "DELETE FROM verification_tombstones WHERE updated_at < ? LIMIT 500", [$tombCutoff]);
                $summary[] = $n . " verification tombstone(s) purged.";
                log_action($pdo, "retention purge: tombstones=" . $n);
            }
            if ($logCutoff !== "" && $counts["logs"] > 0) {
                // Delete only an old id prefix so the hash chain stays
                // contiguous. Record the hash of the last deleted row as the
                // anchor the first remaining hashed row must link to.
                $hashed = audit_logs_hashed($pdo);
                $anchor = (string) ($settings["audit_chain_anchor"] ?? "");
                $maxIdStmt = $pdo->prepare("SELECT MAX(id) FROM logs WHERE created_at < ?");
                $maxIdStmt->execute([$logCutoff]);
                $maxId = (int) $maxIdStmt->fetchColumn();
                $n = 0;
                if ($maxId > 0) {
                    if ($hashed) {
                        $lastDel = $pdo->prepare(
                            "SELECT entry_hash FROM logs WHERE id <= ? AND entry_hash <> '' ORDER BY id DESC LIMIT 1"
                        );
                        $lastDel->execute([$maxId]);
                        $lastHash = (string) ($lastDel->fetchColumn() ?: "");
                        if ($lastHash !== "") {
                            $anchor = $lastHash;
                        }
                    }
                    $n = retention_delete_chunks(
                        $pdo,
                        "DELETE FROM logs WHERE id <= ? AND created_at < ? LIMIT 500",
                        [$maxId, $logCutoff]
                    );
                    if ($hashed) {
                        $remainingHashed = (int) $pdo->query(
                            "SELECT COUNT(*) FROM logs WHERE entry_hash <> ''"
                        )->fetchColumn();
                        if ($remainingHashed === 0) {
                            $anchor = "";
                        }
                        save_settings($pdo, ["audit_chain_anchor" => $anchor], "system");
                        $settings["audit_chain_anchor"] = $anchor;
                    }
                }
                $summary[] = $n . " activity log row(s) purged.";
                log_action($pdo, "retention purge: logs=" . $n);
            }
            if ($counts["rate_limits"] > 0) {
                $n = retention_delete_chunks($pdo, "DELETE FROM rate_limits WHERE created_at < ? LIMIT 500", [$rateCutoff]);
                if ($n > 0) {
                    $summary[] = $n . " rate-limit row(s) cleaned.";
                }
            }
            log_action($pdo, "retention cleanup run");
            $done = $summary ? implode(" ", $summary) : "Nothing needed purging.";
        } catch (Throwable $e) {
            error_log("Retention purge failed: " . $e->getMessage());
            $error = "Retention purge could not finish. Check the server log and try again.";
        }
    }
}

$auditState = audit_chain_verify($pdo, (string) ($settings["audit_chain_anchor"] ?? ""));

page_top("Data Retention");
?>
<div class="toolbar-row" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
  <a class="nav-btn" href="admin.php">&larr; Back to admin</a>
  <a class="nav-btn" href="settings.php">Retention settings</a>
  <a class="nav-btn" href="logs.php">Activity log</a>
</div>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
<?php if ($done !== ""): ?><p class="notice-ok" style="padding:10px 12px;border:1px solid #b7dfc2;border-radius:10px;background:#e9f5ec;color:#166534;font-weight:600;"><?= h($done) ?></p><?php endif; ?>

<section class="group-card">
  <h2 class="group-title">Data Retention &amp; Cleanup</h2>
  <p class="hint">Retention windows come from <a href="settings.php">Barangay Settings</a>. 0 days means keep forever / disabled. Purging deletes old request personal data but keeps a minimal verification tombstone (document type, masked name, issue date, expiry/revoked status) so old QR codes still show a result on <code>verify.php</code>. Purged requests cannot be restored from the app — <a href="backup.php">download a database backup</a> first.</p>
  <table style="width:100%;border-collapse:collapse;margin:12px 0;font-size:0.9rem;">
    <tr>
      <th style="text-align:left;padding:6px 0;">Data</th>
      <th style="text-align:left;padding:6px 0;">Setting</th>
      <th style="text-align:left;padding:6px 0;">Cutoff</th>
      <th style="text-align:right;padding:6px 0;">Will purge</th>
    </tr>
    <tr><td style="padding:6px 0;">Requests (resident details)</td><td><?= (int) $settings["request_retention_days"] ?> days</td><td><?= h($requestCutoff !== "" ? $requestCutoff : "off") ?></td><td style="text-align:right;"><?= (int) $counts["requests"] ?> (<?= (int) $counts["requests_verified"] ?> with QR)</td></tr>
    <tr><td style="padding:6px 0;">Certificate edit history (old/new details)</td><td>same as requests</td><td><?= h($requestCutoff !== "" ? $requestCutoff : "off") ?></td><td style="text-align:right;"><?= (int) $counts["edits"] ?></td></tr>
    <tr><td style="padding:6px 0;">Activity log rows</td><td><?= (int) $settings["log_retention_days"] ?> days</td><td><?= h($logCutoff !== "" ? $logCutoff : "off") ?></td><td style="text-align:right;"><?= (int) $counts["logs"] ?></td></tr>
    <tr><td style="padding:6px 0;">Verification tombstones</td><td><?= (int) $settings["verification_retention_days"] ?> days</td><td><?= h($tombCutoff !== "" ? $tombCutoff : "off") ?></td><td style="text-align:right;"><?= (int) $counts["tombstones"] ?></td></tr>
    <tr><td style="padding:6px 0;">Rate-limit rows (older than 1 day)</td><td>automatic</td><td><?= h($rateCutoff) ?></td><td style="text-align:right;"><?= (int) $counts["rate_limits"] ?></td></tr>
  </table>
  <p class="hint">Audit chain: <strong><?= $auditState["ok"] ? "intact" : "BROKEN" ?></strong> — <?= (int) $auditState["hashed"] ?> hashed row(s), <?= (int) $auditState["legacy"] ?> legacy unhashed row(s)<?= $auditState["trimmed"] ? ", trimmed anchor verified" : "" ?><?= !$auditState["ok"] ? " — " . h($auditState["reason"]) : "" ?>.</p>
  <form method="post" style="margin-top:12px;">
    <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
    <label style="display:block;margin-bottom:8px;">
      <span class="field-label">Type PURGE to confirm permanent deletion of the rows above</span>
      <input type="text" name="confirm" autocomplete="off" placeholder="PURGE" style="max-width:220px;">
    </label>
    <button type="submit" onclick="return confirm('Purge old records now? Make sure you have a database backup first.')">Run retention cleanup</button>
  </form>
</section>
<?php
page_bottom();
