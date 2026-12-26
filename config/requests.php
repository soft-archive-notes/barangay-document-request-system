<?php
// Shared request rules + creation used by the public API and the staff
// assisted/walk-in encoding form. Keep this list in sync with index.html.

require_once __DIR__ . "/schema.php";
require_once __DIR__ . "/settings.php";

function request_document_types(): array {
    return [
        "indigency"  => ["Medical assistance", "Burial assistance", "School / scholarship", "Legal assistance", "Other"],
        "clearance"  => ["Employment", "Government transaction", "ID application", "Travel", "Other"],
        "residency"  => ["Employment", "School / scholarship", "Government transaction", "ID application", "Other"],
        "business"   => ["Business permit", "Business permit renewal", "Loan application"],
        "good_moral" => ["Employment", "School / scholarship", "Travel", "Other"],
        "jobseeker"  => ["Employment"],
        "cedula"     => ["Employment", "Government transaction", "Business permit", "Other"],
    ];
}

// Base minimum age per document type. Clearance may be lower (15) when the
// purpose is first-time jobseeking (RA 11261); see request_min_age().
function request_min_ages(): array {
    return [
        "indigency" => 15, "residency" => 15, "good_moral" => 15, "jobseeker" => 15,
        "clearance" => 18, "business" => 18, "cedula" => 18,
    ];
}

// Effective minimum age given document type + purpose.
function request_min_age(string $documentType, string $purpose = ""): int {
    $base = request_min_ages();
    $min = $base[$documentType] ?? 18;
    if ($documentType === "clearance" && $purpose === "Employment") {
        // First-time jobseeking clearance (RA 11261) allows 15-17 with guardian.
        $min = min($min, 15);
    }
    return $min;
}

function request_normalize_middle(string $middle): string {
    $middle = trim($middle);
    if (preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', $middle)) {
        return "";
    }
    return $middle;
}

/**
 * Validate resident request input.
 * Returns [array $data, array $errors] where $errors is field => message.
 */
function request_validate(array $input, bool $requireConsent = true): array {
    $docs = request_document_types();
    $minAge = null; // resolved after document_type + purpose known

    $data = [
        "first" => trim((string) ($input["first"] ?? "")),
        "middle" => request_normalize_middle((string) ($input["middle"] ?? "")),
        "last" => trim((string) ($input["last"] ?? "")),
        "sex" => trim((string) ($input["sex"] ?? "")),
        "birthdate" => trim((string) ($input["birthdate"] ?? "")),
        "address" => trim((string) ($input["address"] ?? "")),
        "document_type" => trim((string) ($input["document_type"] ?? "")),
        "purpose" => trim((string) ($input["purpose"] ?? "")),
        "details" => trim((string) ($input["details"] ?? "")),
        "consent" => !empty($input["consent"]),
        "guardian_name" => trim((string) ($input["guardian_name"] ?? "")),
        "guardian_relationship" => trim((string) ($input["guardian_relationship"] ?? "")),
        "guardian_contact" => trim((string) ($input["guardian_contact"] ?? "")),
        "guardian_consent" => !empty($input["guardian_consent"]),
    ];

    $errors = [];

    $age = null;
    $bd = DateTime::createFromFormat("!Y-m-d", $data["birthdate"]);
    if ($bd && $bd->format("Y-m-d") === $data["birthdate"] && $bd <= new DateTime("today")) {
        $age = $bd->diff(new DateTime("today"))->y;
    }
    if ($age === null || $age > 120) {
        $errors["birthdate"] = "Please enter a valid birthdate.";
    } else {
        $minAge = request_min_age($data["document_type"], $data["purpose"]);
        if ($age < $minAge) {
            $errors["birthdate"] = "You must be at least " . $minAge . " years old to request this document.";
        }
        // Guardian details and consent are required for eligible minors (under 18).
        if ($age < 18 && !isset($errors["birthdate"])) {
            if ($data["guardian_name"] === "") {
                $errors["guardian_name"] = "Please enter the parent/guardian's name.";
            }
            if ($data["guardian_relationship"] === "") {
                $errors["guardian_relationship"] = "Please enter the relationship to the applicant.";
            }
            if ($data["guardian_contact"] === "") {
                $errors["guardian_contact"] = "Please enter the parent/guardian's contact number.";
            }
            if (!$data["guardian_consent"]) {
                $errors["guardian_consent"] = "Please confirm that the parent/guardian consents to this request.";
            }
        } elseif ($age >= 18) {
            // Adult applicants do not need guardian data; drop any stray values.
            $data["guardian_name"] = "";
            $data["guardian_relationship"] = "";
            $data["guardian_contact"] = "";
            $data["guardian_consent"] = false;
        }
    }
    $data["age"] = $age;

    if ($data["first"] === "") {
        $errors["first"] = "Please enter your first name.";
    }
    if ($data["last"] === "") {
        $errors["last"] = "Please enter your last name.";
    }
    if (!in_array($data["sex"], ["Male", "Female"], true)) {
        $errors["sex"] = "Please select your sex.";
    }
    if (!isset($docs[$data["document_type"]])) {
        $errors["document_type"] = "Please select a document type.";
    } elseif (!in_array($data["purpose"], $docs[$data["document_type"]], true)) {
        $errors["purpose"] = "Please select a purpose.";
    }
    if ($data["address"] === "") {
        $errors["address"] = "Please enter your address.";
    }
    if (isset($docs[$data["document_type"]]) && $data["document_type"] === "business" && $data["details"] === "") {
        $errors["details"] = "Please enter your business name and type.";
    }
    if ($data["purpose"] === "Other" && $data["details"] === "") {
        $errors["details"] = "Please describe the purpose when you select Other.";
    }
    if ($requireConsent && !$data["consent"]) {
        $errors["consent"] = "You must consent to the Privacy Notice before submitting.";
    }
    if (
        strlen($data["first"]) > 100 ||
        strlen($data["middle"]) > 100 ||
        strlen($data["last"]) > 100 ||
        strlen($data["address"]) > 255 ||
        strlen($data["details"]) > 255 ||
        strlen($data["guardian_name"]) > 100 ||
        strlen($data["guardian_relationship"]) > 50 ||
        strlen($data["guardian_contact"]) > 50
    ) {
        $errors["form"] = "One or more fields are too long.";
    }

    return [$data, $errors];
}

/**
 * Insert a validated request and return ["id" => int, "reference" => string].
 * Throws on database errors so callers can roll back / report.
 */
function request_create(PDO $pdo, array $data, string $source = "online"): array {
    $privacyVersion = "1.0";
    try {
        $configured = trim((string) (get_settings($pdo)["privacy_notice_version"] ?? ""));
        if ($configured !== "") {
            $privacyVersion = $configured;
        }
    } catch (Throwable $e) {
        error_log("Privacy notice version lookup failed: " . $e->getMessage());
    }
    $source = $source === "walk_in" ? "walk_in" : "online";

    $pdo->beginTransaction();
    try {
        $cols = [
            "first_name", "middle_name", "last_name", "sex", "birthdate",
            "address", "document_type", "purpose", "details",
        ];
        $holders = ["?", "?", "?", "?", "?", "?", "?", "?", "?"];
        $params = [
            $data["first"], $data["middle"], $data["last"], $data["sex"], $data["birthdate"],
            $data["address"], $data["document_type"], $data["purpose"], $data["details"],
        ];
        if (
            db_has_column($pdo, "requests", "consent_given_at")
            && db_has_column($pdo, "requests", "privacy_notice_version")
        ) {
            $cols[] = "consent_given_at";
            $holders[] = "NOW()";
            $cols[] = "privacy_notice_version";
            $holders[] = "?";
            $params[] = $privacyVersion;
        }
        if (db_has_column($pdo, "requests", "source")) {
            $cols[] = "source";
            $holders[] = "?";
            $params[] = $source;
        }
        $isMinor = isset($data["age"]) && (int) $data["age"] < 18;
        if ($isMinor) {
            // Never save a minor's request if the guardian columns are missing;
            // silently dropping consent data would be worse than an error.
            foreach (["guardian_name", "guardian_relationship", "guardian_contact", "guardian_consent_at"] as $guardianCol) {
                if (!db_has_column($pdo, "requests", $guardianCol)) {
                    throw new RuntimeException("Database upgrade required before saving parent/guardian details.");
                }
            }
            $cols[] = "guardian_name";
            $holders[] = "?";
            $params[] = $data["guardian_name"] ?? "";
            $cols[] = "guardian_relationship";
            $holders[] = "?";
            $params[] = $data["guardian_relationship"] ?? "";
            $cols[] = "guardian_contact";
            $holders[] = "?";
            $params[] = $data["guardian_contact"] ?? "";
            $cols[] = "guardian_consent_at";
            $holders[] = "NOW()";
        }
        $sql = "INSERT INTO requests (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $holders) . ")";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $id = (int) $pdo->lastInsertId();

        $chars = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM requests WHERE request_number = ? AND id != ?");
        do {
            $randCode = "";
            for ($i = 0; $i < 6; $i++) {
                $randCode .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $reference = "IND-" . date("Ymd") . "-" . $randCode;
            $checkStmt->execute([$reference, $id]);
        } while ((int) $checkStmt->fetchColumn() > 0);

        $update = $pdo->prepare("UPDATE requests SET request_number = ? WHERE id = ?");
        $update->execute([$reference, $id]);

        $pdo->commit();
        return ["id" => $id, "reference" => $reference];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
