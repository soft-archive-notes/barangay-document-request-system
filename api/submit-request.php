<?php

header("Content-Type: application/json; charset=UTF-8");

// Use Philippine time for the request number
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/ratelimit.php";
require_once __DIR__ . "/../config/schema.php";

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

// Receive form information
$first = trim($_POST["first"] ?? "");
$middle = trim($_POST["middle"] ?? "");
if (preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', $middle)) { $middle = ""; }
$last = trim($_POST["last"] ?? "");
$sex = trim($_POST["sex"] ?? "");
$birthdate = trim($_POST["birthdate"] ?? "");
$address = trim($_POST["address"] ?? "");
$docType = trim($_POST["document_type"] ?? "");
$purpose = trim($_POST["purpose"] ?? "");
$details = trim($_POST["details"] ?? "");
$consent = isset($_POST["consent"]);

// Allowed document types and the purposes allowed for each
// (keep this list the same as the one in index.html)
$docs = [
    "indigency" => ["Medical assistance", "Burial assistance", "School / scholarship", "Legal assistance", "Other"],
    "clearance" => ["Employment", "Government transaction", "ID application", "Travel", "Other"],
    "residency" => ["Employment", "School / scholarship", "Government transaction", "ID application", "Other"],
    "business"  => ["Business permit", "Business permit renewal", "Loan application"],
    "good_moral" => ["Employment", "School / scholarship", "Travel", "Other"],
    "jobseeker" => ["Employment"],
    "cedula"    => ["Employment", "Government transaction", "Business permit", "Other"],
];

// Minimum age per document type (change the numbers here and in index.html)
$minAge = [
    "indigency" => 18, "clearance" => 18, "residency" => 18, "business" => 18,
    "good_moral" => 18, "jobseeker" => 18, "cedula" => 18,
];

// Check the birthdate and work out the age today (Philippine time)
$age = null;
$bd = DateTime::createFromFormat("!Y-m-d", $birthdate);
if ($bd && $bd->format("Y-m-d") === $birthdate && $bd <= new DateTime("today")) {
    $age = $bd->diff(new DateTime("today"))->y;
}
if ($age === null || $age > 120) {
    http_response_code(422);
    echo json_encode(["error" => "Please enter a valid birthdate."]);
    exit;
}
if (isset($minAge[$docType]) && $age < $minAge[$docType]) {
    http_response_code(422);
    echo json_encode(["error" => "You must be at least " . $minAge[$docType] . " years old to request this document."]);
    exit;
}

// Validate required fields
if (
    $first === "" ||
    $last === "" ||
    $address === "" ||
    !in_array($sex, ["Male", "Female"], true) ||
    !isset($docs[$docType]) ||
    !in_array($purpose, $docs[$docType], true) ||
    ($docType === "business" && $details === "")
) {
    http_response_code(422);
    echo json_encode(["error" => "Please provide valid information."]);
    exit;
}
if (!$consent) {
    http_response_code(422);
    echo json_encode(["error" => "You must consent to the Privacy Notice before submitting."]);
    exit;
}

// "Other" is only useful when the resident explains the purpose.
if ($purpose === "Other" && $details === "") {
    http_response_code(422);
    echo json_encode(["error" => "Please describe the purpose when you select Other."]);
    exit;
}

// Check field lengths
if (
    strlen($first) > 100 ||
    strlen($middle) > 100 ||
    strlen($last) > 100 ||
    strlen($address) > 255 ||
    strlen($details) > 255
) {
    http_response_code(422);
    echo json_encode(["error" => "One or more fields are too long."]);
    exit;
}

try {

    $pdo->beginTransaction();

    // Save the application. The consent columns come from the migration, so
    // fall back to the original column list until it has been applied.
    if (
        db_has_column($pdo, "requests", "consent_given_at")
        && db_has_column($pdo, "requests", "privacy_notice_version")
    ) {
        $sql = "INSERT INTO requests
            (first_name, middle_name, last_name, sex, birthdate,
             address, document_type, purpose, details,
             consent_given_at, privacy_notice_version)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)";
        $params = [
            $first,
            $middle,
            $last,
            $sex,
            $birthdate,
            $address,
            $docType,
            $purpose,
            $details,
            "1.0",
        ];
    } else {
        $sql = "INSERT INTO requests
            (first_name, middle_name, last_name, sex, birthdate,
             address, document_type, purpose, details)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $params = [
            $first,
            $middle,
            $last,
            $sex,
            $birthdate,
            $address,
            $docType,
            $purpose,
            $details,
        ];
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // Generate database-based reference number
    $id = $pdo->lastInsertId();

    $chars = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE request_number = ? AND id != ?");
    do {
        $randCode = "";
        for ($i = 0; $i < 6; $i++) {
            $randCode .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $reference = "IND-" . date("Ymd") . "-" . $randCode;
        $checkStmt->execute([$reference, $id]);
    } while ((int)$checkStmt->fetchColumn() > 0);

    // Update the request
    $update = $pdo->prepare(
        "UPDATE requests
         SET request_number = ?
         WHERE id = ?"
    );

    $update->execute([$reference, $id]);

    $pdo->commit();

    // Return successful response
    echo json_encode([
        "success" => true,
        "request_number" => $reference,
        "message" => "Request submitted successfully."
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode(["error" => "Unable to submit request. Please try again."]);
}
