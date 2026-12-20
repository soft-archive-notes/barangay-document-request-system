<?php

header("Content-Type: application/json; charset=UTF-8");

// Use Philippine time for the request number
date_default_timezone_set("Asia/Manila");

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/ratelimit.php";
require_once __DIR__ . "/../config/document.php";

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
$requestedType = strtolower(trim((string) ($_POST["document_type"] ?? clearance_document_type())));
if ($requestedType === "") { $requestedType = clearance_document_type(); }
$purpose = trim($_POST["purpose"] ?? "");
$details = trim($_POST["details"] ?? "");

// This portal accepts Barangay Clearance requests only.
$docType = clearance_document_type();
$purposes = clearance_purposes();
$minAge = clearance_min_age();

if ($requestedType !== $docType) {
    http_response_code(422);
    echo json_encode(["error" => "This portal accepts Barangay Clearance requests only."]);
    exit;
}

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
if ($age < $minAge) {
    http_response_code(422);
    echo json_encode(["error" => "You must be at least " . $minAge . " years old to request a Barangay Clearance."]);
    exit;
}

// Validate required fields
if (
    $first === "" ||
    $last === "" ||
    $address === "" ||
    !in_array($sex, ["Male", "Female"], true) ||
    !in_array($purpose, $purposes, true)
) {
    http_response_code(422);
    echo json_encode(["error" => "Please provide valid information."]);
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

    // Save the application
    $sql = "INSERT INTO requests
        (first_name, middle_name, last_name, sex, birthdate,
         address, document_type, purpose, details)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $first,
        $middle,
        $last,
        $sex,
        $birthdate,
        $address,
        $docType,
        $purpose,
        $details
    ]);

    // Generate database-based reference number
    $id = $pdo->lastInsertId();

    $chars = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE request_number = ? AND id != ?");
    do {
        $randCode = "";
        for ($i = 0; $i < 6; $i++) {
            $randCode .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $reference = "CLR-" . date("Ymd") . "-" . $randCode;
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
