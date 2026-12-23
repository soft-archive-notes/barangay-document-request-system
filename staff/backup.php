<?php
// Admin-only database backup download.
// Streams a timestamped SQL (or .sql.gz) dump directly to the browser. No
// backup file is ever written under htdocs or anywhere on the server.

require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/backup.php";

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
$actor = (string) ($_SESSION["username"] ?? "admin");
$streaming = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $action = (string) ($_POST["action"] ?? "");
    if ($action !== "download") {
        $error = "Unknown backup action.";
    } else {
        try {
            $tables = backup_prepare($pdo);
            if (!$tables) {
                $error = "No tables were found in the connected database.";
            } else {
                $useGzip = function_exists("deflate_init") && function_exists("deflate_add");
                $stamp = date("Ymd-His");
                $filename = "barangay-backup-" . $stamp . ($useGzip ? ".sql.gz" : ".sql");

                // Record the download before the response starts. The backup
                // itself contains resident data and password hashes, so the
                // dashboard reminder is the only persistent record we keep.
                $now = date("Y-m-d H:i:s");
                save_settings($pdo, ["last_backup_at" => $now], $actor);
                log_action($pdo, "downloaded database backup (" . count($tables) . " tables)");

                if (function_exists("set_time_limit")) {
                    @set_time_limit(0);
                }
                header("Content-Type: " . ($useGzip ? "application/gzip" : "application/sql") . "; charset=utf-8");
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
                header("Pragma: no-cache");
                header("X-Content-Type-Options: nosniff");
                header("X-Robots-Tag: noindex, nofollow");
                $streaming = true;

                $deflate = $useGzip ? deflate_init(ZLIB_ENCODING_GZIP, ["level" => 6]) : null;
                $write = function (string $chunk) use (&$deflate, $useGzip): void {
                    if ($useGzip && $deflate !== null) {
                        $out = deflate_add($deflate, $chunk, ZLIB_NO_FLUSH);
                        if ($out !== false && $out !== "") {
                            echo $out;
                        }
                    } else {
                        echo $chunk;
                    }
                    if (function_exists("flush")) {
                        @flush();
                    }
                };

                $write("-- Barangay Document Request System database backup\n");
                $write("-- Generated: " . date("Y-m-d H:i:s") . " Asia/Manila\n");
                $write("-- Restore into a fresh test database first. See docs/BACKUP_RESTORE.md.\n\n");
                $write("SET NAMES utf8mb4;\n");
                $write("SET FOREIGN_KEY_CHECKS=0;\n\n");

                $totalRows = 0;
                foreach ($tables as $table) {
                    $name = (string) $table["name"];
                    $write("-- Table: " . $name . "\n");
                    $write("DROP TABLE IF EXISTS " . backup_quote_identifier($name) . ";\n");
                    $write($table["create"] . ";\n\n");
                    $rowCount = backup_dump_rows($pdo, $name, $write);
                    $totalRows += $rowCount;
                    $write("\n");
                }
                $write("SET FOREIGN_KEY_CHECKS=1;\n");

                if ($useGzip && $deflate !== null) {
                    $tail = deflate_add($deflate, "", ZLIB_FINISH);
                    if ($tail !== false && $tail !== "") {
                        echo $tail;
                    }
                }
                exit;
            }
        } catch (Throwable $e) {
            error_log("Backup download failed: " . $e->getMessage());
            if ($streaming || headers_sent()) {
                // A partial download cannot be turned into an HTML error page.
                // End the response so the browser drops/retains the file for retry.
                exit;
            }
            $error = "Could not create the database backup right now. Please try again.";
        }
    }
}

$settings = get_settings($pdo);
$lastStamp = (string) ($settings["last_backup_at"] ?? "");
$status = backup_status($lastStamp);
$hasGzip = function_exists("deflate_init") && function_exists("deflate_add");

page_top("Backup & Continuity");
?>
<style>
  .backup-ok {
    margin: 0 0 14px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #e7f6ec;
    color: #156936;
    border: 1px solid #b7e0c4;
    font-size: 0.88rem;
  }
  .backup-warn {
    margin: 0 0 14px;
    padding: 12px 14px;
    border-radius: 10px;
    background: #fff6e0;
    color: #8a5300;
    border: 1px solid #f2d18b;
    font-size: 0.9rem;
    line-height: 1.5;
  }
  .backup-warn strong { color: #7a4700; }
  .backup-status {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
  }
  @media (max-width: 560px) { .backup-status { grid-template-columns: 1fr; } }
  .backup-stat {
    border: 1px solid var(--line-soft);
    border-radius: 10px;
    padding: 12px 14px;
    background: var(--surface-soft);
  }
  .backup-stat .label {
    font-size: 0.72rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: var(--label);
  }
  .backup-stat .value { font-size: 1rem; font-weight: 700; color: var(--accent); margin-top: 3px; }
  .backup-notes { margin: 12px 0 0; padding-left: 20px; font-size: 0.86rem; color: var(--label); line-height: 1.6; }
  .backup-notes li { margin-bottom: 4px; }
  .hint-text { display: block; margin-top: 6px; font-size: 0.82rem; color: var(--label); }
</style>

<div style="margin-bottom:14px; display:flex; gap:10px; flex-wrap:wrap;">
  <a class="nav-btn" href="admin.php">&larr; Back to admin</a>
  <a class="nav-btn" href="logs.php">Activity Log</a>
  <a class="nav-btn" href="retention.php">Data Retention</a>
  <a class="nav-btn" href="profile.php">Profile &amp; Branding</a>
</div>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

<?php if ($status["due"]): ?>
  <p class="backup-warn">
    <strong>Backup reminder:</strong>
    <?php if ($status["age_days"] === null): ?>
      No database backup has been downloaded from this portal yet. Download one now and store it outside the website.
    <?php else: ?>
      The last recorded backup was <strong><?= h($status["age_days"]) ?> day<?= $status["age_days"] === 1 ? "" : "s" ?> ago</strong> (<?= h($status["last"]) ?>). Download a fresh backup now and store it securely off-site.
    <?php endif; ?>
  </p>
<?php endif; ?>

<section class="group-card">
  <h2 class="group-title">Database Backup</h2>
  <div class="backup-status">
    <div class="backup-stat">
      <div class="label">Last backup</div>
      <div class="value"><?= $status["age_days"] === null ? "Never recorded" : h($status["last"]) ?></div>
      <div class="hint-text"><?= h($status["label"]) ?> · Reminder after 7 days</div>
    </div>
    <div class="backup-stat">
      <div class="label">Download format</div>
      <div class="value"><?= $hasGzip ? "Compressed SQL (.sql.gz)" : "Plain SQL (.sql)" ?></div>
      <div class="hint-text">Contains schema + data, including resident records and password hashes</div>
    </div>
  </div>

  <p class="hint-text" style="margin:0 0 12px;">
    Download a timestamped SQL dump of every table. The file is streamed straight to your browser and is never stored under the website folder. Keep it outside <code>htdocs</code>, store it securely (it contains resident personal data and staff password hashes), and delete old copies according to the barangay retention policy.
  </p>

  <form method="post" onsubmit="return confirm('This backup contains resident personal data and password hashes. Store it securely outside the website and delete it when no longer needed. Continue?');">
    <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="download">
    <button type="submit">Download database backup</button>
  </form>

  <ul class="backup-notes">
    <li>Free hosting may not provide cron jobs: do a manual weekly backup and before every migration, purge, or bulk change.</li>
    <li>Test a restore into a separate test database periodically. An untested backup is not a verified backup.</li>
    <li>Every download is recorded in the <a href="logs.php">Activity Log</a> and updates the last-backup reminder above.</li>
    <li>Restore/import steps and the weekly backup policy are documented in <code>docs/BACKUP_RESTORE.md</code> in the repository.</li>
  </ul>
</section>
<?php
page_bottom();
