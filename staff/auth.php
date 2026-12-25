<?php
// Include-only helper: deny direct HTTP requests instead of returning an empty 200.
if (realpath((string) ($_SERVER["SCRIPT_FILENAME"] ?? "")) === realpath(__FILE__)) {
    http_response_code(404);
    header("Content-Type: text/plain; charset=utf-8");
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    exit("Not found.");
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    $https = (!empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off")
        || ((int) ($_SERVER["SERVER_PORT"] ?? 0) === 443)
        || strtolower(trim(explode(",", (string) ($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? ""))[0])) === "https";
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");
    ini_set("session.cookie_httponly", "1");
    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => $https,
        "httponly" => true,
        "samesite" => "Lax",
    ]);
    session_start();
}

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/office.php";

define("SESSION_IDLE_TIMEOUT", 1800);
define("SESSION_ABSOLUTE_TIMEOUT", 43200);
define("AUTH_DUMMY_PASSWORD_HASH", '$2y$12$n0Ko9H/39hNxzkB7EhLek.7YZZ5AyuV1tDlQ.vXNCdEqieDyFe4U6');

require_once __DIR__ . "/../config/schema.php";
require_once __DIR__ . "/../config/audit.php";

function auth_clear_cookie(): void {
    if (!ini_get("session.use_cookies")) {
        return;
    }
    $params = session_get_cookie_params();
    setcookie(session_name(), "", [
        "expires" => time() - 42000,
        "path" => $params["path"],
        "domain" => $params["domain"] ?? "",
        "secure" => (bool) ($params["secure"] ?? false),
        "httponly" => (bool) ($params["httponly"] ?? true),
        "samesite" => $params["samesite"] ?? "Lax",
    ]);
}

function auth_destroy_session(): void {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        auth_clear_cookie();
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function auth_load_account(PDO $pdo, int $staffId): ?array {
    $columns = db_table_columns($pdo, "staff");
    $fields = ["id", "username", "role"];
    foreach (["status", "session_version", "must_change_password"] as $col) {
        if (in_array($col, $columns, true)) {
            $fields[] = $col;
        }
    }
    try {
        $stmt = $pdo->prepare("SELECT " . implode(", ", $fields) . " FROM staff WHERE id = ?");
        $stmt->execute([$staffId]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        error_log("Account load failed: " . $e->getMessage());
        return null;
    }
    if (!$row) {
        return null;
    }
    $row["id"] = (int) $row["id"];
    $row["username"] = (string) $row["username"];
    $row["role"] = (string) $row["role"];
    $row["status"] = isset($row["status"]) ? (string) $row["status"] : "active";
    $row["session_version"] = isset($row["session_version"]) ? (int) $row["session_version"] : null;
    $row["must_change_password"] = !empty($row["must_change_password"]);
    return $row;
}

function enforce_session_timeout(?PDO $pdo = null): void {
    if (!isset($_SESSION["staff_id"])) {
        return;
    }
    $now = time();
    $last = (int) ($_SESSION["last_activity"] ?? $now);
    $started = (int) ($_SESSION["login_time"] ?? 0);
    if (($now - $last) >= SESSION_IDLE_TIMEOUT
        || ($started > 0 && ($now - $started) >= SESSION_ABSOLUTE_TIMEOUT)) {
        $actor = (string) ($_SESSION["username"] ?? "");
        $actorId = (int) ($_SESSION["staff_id"] ?? 0);
        if ($pdo instanceof PDO) {
            log_action($pdo, "session expired", "", $actor, $actorId);
        }
        auth_destroy_session();
        header("Location: login.php?timeout=1");
        exit;
    }
    if ($started <= 0) {
        $_SESSION["login_time"] = $now;
    }

    $pdo = $pdo ?? ($GLOBALS["pdo"] ?? null);
    if ($pdo instanceof PDO) {
        $account = auth_load_account($pdo, (int) $_SESSION["staff_id"]);
        if (!$account || $account["status"] !== "active") {
            if ($account) {
                log_action($pdo, "session ended: account disabled", "", $account["username"], $account["id"]);
            }
            auth_destroy_session();
            header("Location: login.php?revoked=1");
            exit;
        }
        if ($account["session_version"] !== null) {
            $sessionVersion = isset($_SESSION["session_version"]) ? (int) $_SESSION["session_version"] : null;
            if ($sessionVersion === null || $sessionVersion !== $account["session_version"]) {
                log_action($pdo, "session ended: credentials changed", "", $account["username"], $account["id"]);
                auth_destroy_session();
                header("Location: login.php?revoked=1");
                exit;
            }
        }
        // Refresh identity/role from the database on every request so role
        // changes and account disabling take effect immediately.
        $_SESSION["username"] = $account["username"];
        $_SESSION["role"] = $account["role"];
        if ($account["must_change_password"] && basename((string) ($_SERVER["SCRIPT_NAME"] ?? "")) !== "account.php") {
            $_SESSION["last_activity"] = $now;
            header("Location: account.php?force=1");
            exit;
        }
    }
    $_SESSION["last_activity"] = $now;
}

function h(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
}

function csrf_token(): string {
    if (empty($_SESSION["csrf"])) {
        $_SESSION["csrf"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf"];
}

function check_token(): void {
    $posted = (string) ($_POST["token"] ?? "");
    $session = (string) ($_SESSION["csrf"] ?? "");
    if ($session === "" || !hash_equals($session, $posted)) {
        http_response_code(403);
        exit("Invalid session token. Reload the page and try again.");
    }
}

function make_log_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    // Only run DDL when the table is actually missing. CREATE TABLE implicitly
    // commits in MySQL/MariaDB even with IF NOT EXISTS, which would break
    // transactions that call log_action() (such as certificate edits).
    $exists = false;
    try {
        $exists = $pdo->query("SHOW TABLES LIKE 'logs'")->fetchColumn() !== false;
    } catch (Throwable $e) {
        $exists = false;
    }
    if (!$exists) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS logs (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                staff_id INT UNSIGNED NOT NULL,
                username VARCHAR(50) NOT NULL,
                action VARCHAR(100) NOT NULL,
                request_number VARCHAR(32) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                prev_hash CHAR(64) NOT NULL DEFAULT '',
                entry_hash CHAR(64) NOT NULL DEFAULT ''
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
    $ready = true;
}

function log_action(PDO $pdo, string $action, string $ref = "", ?string $actor = null, ?int $staffId = null): void {
    try {
        make_log_table($pdo);
        $entry = [
            "staff_id" => $staffId ?? (int) ($_SESSION["staff_id"] ?? 0),
            "username" => mb_substr($actor ?? (string) ($_SESSION["username"] ?? ""), 0, 50),
            "action" => mb_substr($action, 0, 100),
            "request_number" => mb_substr($ref, 0, 32),
        ];
        if (audit_logs_hashed($pdo)) {
            // Serialize chain appends so two concurrent requests cannot link
            // to the same previous hash. Joins an outer transaction when the
            // caller already opened one (e.g. certificate edit + log entry).
            $ownTx = !$pdo->inTransaction();
            if ($ownTx) {
                $pdo->beginTransaction();
            }
            $insertedId = 0;
            try {
                $headStmt = $pdo->query("SELECT entry_hash FROM logs ORDER BY id DESC LIMIT 1 FOR UPDATE");
                $lastHash = $headStmt->fetchColumn();
                $prevHash = $lastHash === false ? "" : (string) $lastHash;
                $entry["created_at"] = (string) $pdo->query("SELECT NOW()")->fetchColumn();
                $stmt = $pdo->prepare(
                    "INSERT INTO logs (staff_id, username, action, request_number, created_at, prev_hash, entry_hash)
                     VALUES (?, ?, ?, ?, ?, ?, '')"
                );
                $stmt->execute([
                    $entry["staff_id"],
                    $entry["username"],
                    $entry["action"],
                    $entry["request_number"],
                    $entry["created_at"],
                    $prevHash,
                ]);
                $insertedId = (int) $pdo->lastInsertId();
                $entry["id"] = $insertedId;
                $entryHash = audit_entry_hash($entry, $prevHash);
                $hashStmt = $pdo->prepare("UPDATE logs SET entry_hash = ? WHERE id = ?");
                $hashStmt->execute([$entryHash, $insertedId]);
                if ($ownTx) {
                    $pdo->commit();
                }
            } catch (Throwable $e) {
                if ($insertedId > 0) {
                    try {
                        $pdo->prepare("DELETE FROM logs WHERE id = ? AND entry_hash = ''")->execute([$insertedId]);
                    } catch (Throwable $cleanupError) {
                        error_log("Audit cleanup failed: " . $cleanupError->getMessage());
                    }
                }
                if ($ownTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO logs (staff_id, username, action, request_number) VALUES (?, ?, ?, ?)"
            );
            $stmt->execute([
                $entry["staff_id"],
                $entry["username"],
                $entry["action"],
                $entry["request_number"],
            ]);
        }
    } catch (Throwable $e) {
        error_log("Activity log failed: " . $e->getMessage());
    }
}

function account_form(string $buttonLabel, string $error = ""): void {
    $token = h(csrf_token());
    echo '<section class="group-card">';
    if ($error !== "") {
        echo '<p class="error">' . h($error) . '</p>';
    }
    echo '<form method="post">
        <input type="hidden" name="token" value="' . $token . '">
        <div class="grid-2">
          <label>
            <span class="field-label">Username</span>
            <input name="username" required autocomplete="username">
          </label>
          <label>
            <span class="field-label">Password</span>
            <input type="password" id="pw" name="password" required autocomplete="current-password">
          </label>
        </div>
        <label class="check-row">
          <input type="checkbox" onclick="document.getElementById(\'pw\').type = this.checked ? \'text\' : \'password\'">
          <span>Show password</span>
        </label>
        <div class="actions-row">
          <button>' . h($buttonLabel) . '</button>
        </div>
    </form>
    </section>';
}

function page_top(string $title): void {
    echo '<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>' . h($title) . ' — Barangay Staff</title>
  <style>
    :root {
      --bg: #f3f5f8;
      --card: #ffffff;
      --surface-soft: #f8fafc;
      --ink: #1e293b;
      --muted: #94a3b8;
      --label: #64748b;
      --line: #cbd5e1;
      --line-soft: #e2e8f0;
      --accent: #143263;
      --accent-2: #1e427d;
      --gold: #c68a12;
      --on: #ffffff;
      --bad: #b91c1c;
      --bad-bg: #fef2f2;
      --bad-line: #fecaca;
      --shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      padding: 24px 16px 56px;
      background: var(--bg);
      color: var(--ink);
      font: 15px/1.5 "Public Sans", system-ui, -apple-system, sans-serif;
      overflow-x: hidden;
    }
    .wrap { max-width: 860px; margin: 0 auto; }
    .top-bar {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 18px;
    }
    .brand-kicker {
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: var(--gold);
    }
    h1 {
      margin: 2px 0 0;
      font-size: 1.45rem;
      font-weight: 700;
      color: var(--accent);
      letter-spacing: -0.02em;
    }
    .nav-actions { display: flex; gap: 10px; flex-wrap: wrap; }
    .nav-btn {
      font-size: 0.85rem;
      font-weight: 600;
      color: var(--accent);
      text-decoration: none;
      padding: 8px 14px;
      background: var(--card);
      border: 1px solid var(--line);
      border-radius: 8px;
      box-shadow: var(--shadow);
      white-space: nowrap;
    }
    .nav-btn:hover { border-color: var(--accent); background: var(--surface-soft); }
    .group-card {
      background: var(--card);
      border: 1px solid var(--line-soft);
      border-radius: 12px;
      padding: 20px 22px;
      box-shadow: var(--shadow);
      margin-bottom: 16px;
    }
    @media (max-width: 600px) {
      .group-card { padding: 16px; }
    }
    .group-title {
      margin: 0 0 14px;
      font-size: 1rem;
      font-weight: 700;
      color: var(--ink);
    }
    .grid-2 {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 14px 16px;
    }
    @media (max-width: 640px) {
      .grid-2 { grid-template-columns: 1fr; }
    }
    label { display: block; }
    .field-label {
      display: block;
      font-size: 0.82rem;
      font-weight: 500;
      color: var(--label);
      margin-bottom: 6px;
    }
    input, select {
      width: 100%;
      padding: 10px 12px;
      border: 1px solid var(--line);
      border-radius: 8px;
      background: var(--card);
      color: var(--ink);
      font-family: inherit;
      font-size: 0.95rem;
      line-height: 1.35;
    }
    input::placeholder { color: var(--muted); }
    input:focus, select:focus {
      outline: none;
      border-color: var(--accent);
      box-shadow: 0 0 0 3px rgba(20, 50, 99, 0.1);
    }
    .check-row {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      margin-top: 12px;
      font-size: 0.86rem;
      color: var(--label);
      cursor: pointer;
    }
    .check-row input[type="checkbox"] {
      width: auto;
      margin: 0;
    }
    .actions-row {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      margin-top: 14px;
      flex-wrap: wrap;
    }
    button {
      padding: 10px 18px;
      border: 0;
      border-radius: 8px;
      background: var(--accent);
      color: var(--on);
      font-family: inherit;
      font-size: 0.92rem;
      font-weight: 600;
      line-height: 1.2;
      cursor: pointer;
    }
    button:hover { background: var(--accent-2); }
    button:disabled { opacity: 0.55; cursor: not-allowed; }
    .error {
      margin: 0 0 14px;
      padding: 10px 12px;
      border-radius: 8px;
      background: var(--bad-bg);
      color: var(--bad);
      border: 1px solid var(--bad-line);
      font-size: 0.88rem;
    }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="top-bar">
      <div>
        <div class="brand-kicker">Barangay Service Portal</div>
        <h1>' . h($title) . '</h1>
      </div>
      <div class="nav-actions">
        <a class="nav-btn" href="../index.html">Public Form</a>
      </div>
    </div>';
}

function page_bottom(): void {
    echo '  </div>
</body>
</html>';
}
