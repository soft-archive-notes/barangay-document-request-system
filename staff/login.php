<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/ratelimit.php";

if (isset($_SESSION["staff_id"])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $username = trim((string) ($_POST["username"] ?? ""));
    $password = (string) ($_POST["password"] ?? "");
    $rlUser = strtolower($username);
    $blocked = rl_too_many($pdo, "login_user", $rlUser, 5, 900)
        || rl_too_many($pdo, "login_ip", rl_ip(), 20, 900);

    $stmt = $pdo->prepare("SELECT * FROM staff WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    $hash = $user ? (string) $user["password_hash"] : AUTH_DUMMY_PASSWORD_HASH;
    $passwordOk = password_verify($password, $hash);
    $statusOk = !$user || !isset($user["status"]) || (string) $user["status"] === "active";

    if (!$blocked && $user && $passwordOk && $statusOk) {
        session_regenerate_id(true);
        unset($_SESSION["csrf"]);
        $_SESSION["staff_id"] = (int) $user["id"];
        $_SESSION["username"] = (string) $user["username"];
        $_SESSION["role"] = (string) $user["role"];
        $_SESSION["session_version"] = isset($user["session_version"]) ? (int) $user["session_version"] : 1;
        $_SESSION["login_time"] = time();
        $_SESSION["last_activity"] = time();

        $columns = db_table_columns($pdo, "staff");
        try {
            if (in_array("last_login_at", $columns, true)) {
                $pdo->prepare("UPDATE staff SET last_login_at = NOW() WHERE id = ?")
                    ->execute([(int) $user["id"]]);
            }
            if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                $pdo->prepare("UPDATE staff SET password_hash = ? WHERE id = ?")
                    ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $user["id"]]);
            }
        } catch (Throwable $e) {
            error_log("Login bookkeeping failed: " . $e->getMessage());
        }

        rl_clear($pdo, "login_user", $rlUser);
        log_action($pdo, "login success");
        header("Location: dashboard.php");
        exit;
    }

    if ($blocked) {
        $error = "Too many attempts. Try again in 15 minutes.";
        log_action($pdo, "login blocked: " . mb_substr($username, 0, 60), "", "guest", 0);
    } else {
        rl_hit($pdo, "login_user", $rlUser);
        rl_hit($pdo, "login_ip", rl_ip());
        if ($user && $passwordOk && !$statusOk) {
            log_action($pdo, "login denied (disabled): " . mb_substr($username, 0, 50), "", "guest", 0);
        } else {
            log_action($pdo, "login failed: " . mb_substr($username, 0, 60), "", "guest", 0);
        }
        $error = "Wrong username or password.";
    }
}

page_top("Staff Login");
echo '<style>
  .capstone-notice{margin:0 0 14px;padding:12px 14px;border-radius:8px;background:#fff6e0;color:#8a5300;border:1px solid #f2d18b;font-size:14px;font-weight:600;text-align:center}
</style>';
echo '<h2 class="group-title">Sign In</h2>';
echo '<div class="capstone-notice">
  <strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data. Do not enter real personal information.
</div>';
if (isset($_GET["revoked"]) && $_GET["revoked"] === "1" && $error === "") {
    $error = "Your session is no longer valid because the account changed. Please log in again.";
} elseif (isset($_GET["timeout"]) && $_GET["timeout"] === "1" && $error === "") {
    $error = "Your session expired. Please log in again.";
}

account_form("Log in", $error);
page_bottom();
