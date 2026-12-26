<?php
// Public, non-personal info for the request form: Citizen's Charter
// processing-time targets and the current privacy notice version.
header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/processing.php";
require_once __DIR__ . "/../config/fees.php";
require_once __DIR__ . "/../config/requests.php";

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
    $fees = [];
    foreach (fee_document_keys() as $type) {
        $schedule = fee_schedule_for($settings, $type);
        $fees[] = [
            "document_type" => $type,
            "label" => $schedule["label"],
            "amount" => $schedule["amount"],
            "amount_display" => fee_format_money($schedule["amount"]),
            "free" => $schedule["free"],
        ];
    }
    $exemptions = array_values(fee_exemptions_options($settings));
    echo json_encode([
        "privacy_notice_version" => (string) ($settings["privacy_notice_version"] ?? "1.0"),
        "processing_targets" => $targets,
        "fees" => $fees,
        "exemptions" => $exemptions,
        "survey_url" => (string) ($settings["survey_url"] ?? ""),
        "min_ages" => request_min_ages(),
        "clearance_employment_min_age" => request_min_age("clearance", "Employment"),
    ]);
} catch (Throwable $e) {
    error_log("Portal info failed: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Unavailable"]);
}
