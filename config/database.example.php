<?php

// EXAMPLE ONLY. Copy this to database.php and fill in your own details.
// Never upload database.php to GitHub.

date_default_timezone_set("Asia/Manila");

$host = "your-mysql-hostname";
$dbname = "your-database-name";
$username = "your-database-username";
$password = "your-database-password";

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
    // Keep MySQL timestamps on Philippine time, matching PHP.
    $pdo->exec("SET time_zone = '+08:00'");
    // The shared database host clock can drift ahead of PHP's clock. Pin this
    // session's NOW()/CURRENT_TIMESTAMP to PHP's timestamp so audit logs and
    // verification timestamps match Manila time.
    $pdo->exec("SET timestamp = " . (int) time());

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Database connection failed.");
}
