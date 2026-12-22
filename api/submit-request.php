<?php

header("Content-Type: application/json; charset=UTF-8");

// Use Philippine time for the request number
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/ratelimit.php";
require_once __DIR__ . "/../config/requests.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/processing.php";

// Slow down spam: at most 8 requests per visitor and 60 in total every 10 minutes
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $rlIp = rl_ip();
    if (rl_too_many($pdo, "submit_ip", $rlIp, 8, 600) || rl_too_many($pdo, "submit_all", "all", 60, 600)) {
        http_response_code(429);
        echo json_encode(["error" => "Too many requests. Please wait a few minutes and try again."]);
        exit;
    }
    rl_hit($pdo, "submit_ip", $rlIp);
    rl_hit($pdo, "submit_all", "all");
}

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode(["error" => "Method not allowed"]);
    exit;
}

[$data, $errors] = request_validate($_POST, true);
if ($errors) {
    http_response_code(422);
    echo json_encode([
        "error" => reset($errors),
        "errors" => $errors,
    ]);
    exit;
}

try {
    $created = request_create($pdo, $data);

    $settings = get_settings($pdo);
    $targetInfo = processing_target_info($settings, date("Y-m-d H:i:s"), (string) $data["document_type"], "pending");

    // Return successful response
    echo json_encode([
        "success" => true,
        "request_number" => $created["reference"],
        "message" => "Request submitted successfully.",
        "processing_days" => $targetInfo["days"],
        "processing_target_date" => $targetInfo["date"],
        "processing_target_display" => $targetInfo["display"],
        "processing_target_en" => $targetInfo["en"],
        "processing_target_fil" => $targetInfo["fil"],
        "survey_url" => (string) ($settings["survey_url"] ?? ""),
        "privacy_notice_version" => (string) ($settings["privacy_notice_version"] ?? "1.0"),
    ]);
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Unable to submit request. Please try again."]);
}
