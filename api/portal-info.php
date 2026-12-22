<?php
// Public, non-personal info for the request form: Citizen's Charter
// processing-time targets and the current privacy notice version.
header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/processing.php";

try {
    $settings = get_settings($pdo);
    $targets = [];
    foreach (processing_document_types() as $type) {
        $days = processing_days_for($settings, $type);
        $label = processing_days_label($days);
        $targets[] = [
            "document_type" => $type,
            "days" => $days,
            "en" => $label[0],
            "fil" => $label[1],
        ];
    }
    echo json_encode([
        "privacy_notice_version" => (string) ($settings["privacy_notice_version"] ?? "1.0"),
        "processing_targets" => $targets,
        "survey_url" => (string) ($settings["survey_url"] ?? ""),
    ]);
} catch (Throwable $e) {
    error_log("Portal info failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Unavailable"]);
}
