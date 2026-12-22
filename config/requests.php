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

function request_min_ages(): array {
    return [
        "indigency" => 18, "clearance" => 18, "residency" => 18, "business" => 18,
        "good_moral" => 18, "jobseeker" => 18, "cedula" => 18,
    ];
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
    $minAge = request_min_ages();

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
    ];

    $errors = [];

    $age = null;
    $bd = DateTime::createFromFormat("!Y-m-d", $data["birthdate"]);
    if ($bd && $bd->format("Y-m-d") === $data["birthdate"] && $bd <= new DateTime("today")) {
        $age = $bd->diff(new DateTime("today"))->y;
    }
    if ($age === null || $age > 120) {
        $errors["birthdate"] = "Please enter a valid birthdate.";
    } elseif (isset($minAge[$data["document_type"]]) && $age < $minAge[$data["document_type"]]) {
        $errors["birthdate"] = "You must be at least " . $minAge[$data["document_type"]] . " years old to request this document.";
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
        strlen($data["details"]) > 255
    ) {
        $errors["form"] = "One or more fields are too long.";
    }

    return [$data, $errors];
}

/**
 * Insert a validated request and return ["id" => int, "reference" => string].
 * Throws on database errors so callers can roll back / report.
 */
function request_create(PDO $pdo, array $data): array {
    $privacyVersion = "1.0";
    try {
        $configured = trim((string) (get_settings($pdo)["privacy_notice_version"] ?? ""));
        if ($configured !== "") {
            $privacyVersion = $configured;
        }
    } catch (Throwable $e) {
        error_log("Privacy notice version lookup failed: " . $e->getMessage());
    }

    $pdo->beginTransaction();
    try {
        // The consent columns come from the migration, so fall back to the
        // original column list until it has been applied.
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
                $data["first"], $data["middle"], $data["last"], $data["sex"], $data["birthdate"],
                $data["address"], $data["document_type"], $data["purpose"], $data["details"],
                $privacyVersion,
            ];
        } else {
            $sql = "INSERT INTO requests
                (first_name, middle_name, last_name, sex, birthdate,
                 address, document_type, purpose, details)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $params = [
                $data["first"], $data["middle"], $data["last"], $data["sex"], $data["birthdate"],
                $data["address"], $data["document_type"], $data["purpose"], $data["details"],
            ];
        }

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
