<?php
// Pure helpers for the configurable fee schedule, exemptions, OR numbers,
// and release metadata. No database access so tests/unit.php can exercise
// every rule. Barangay policy lives in settings, not in this file.

function fee_document_keys(): array {
    return ["indigency", "clearance", "residency", "business", "good_moral", "jobseeker", "cedula"];
}

function fee_document_names(): array {
    return [
        "indigency" => "Certificate of Indigency",
        "clearance" => "Barangay Clearance",
        "residency" => "Certificate of Residency",
        "business" => "Business Clearance",
        "good_moral" => "Certificate of Good Moral Character",
        "jobseeker" => "First-Time Jobseeker Certification",
        "cedula" => "Cedula Certification",
    ];
}

/** Default editable exemption examples (code | English | Filipino). */
function fee_default_exemptions_text(): string {
    return implode("\n", [
        "RA11261|First-Time Jobseeker (RA 11261)|Unang Beses na Jobseeker (RA 11261)",
        "INDIGENT|Indigent resident|Mahirap na residente",
        "SENIOR|Senior Citizen|Senior Citizen",
        "PWD|Person with Disability (PWD)|May Kapansanan (PWD)",
        "OTHER|Other approved exemption|Iba pang aprubadong exemption",
    ]);
}

/** Normalize a fee amount to "0.00" style, or "" when invalid. */
function fee_amount_normalize($raw): string {
    $raw = trim((string) $raw);
    if ($raw === "") {
        return "";
    }
    $raw = str_replace(",", "", $raw);
    if (!preg_match('/^\d{1,5}(?:\.\d{1,2})?$/', $raw)) {
        return "";
    }
    $value = (float) $raw;
    if ($value < 0 || $value > 99999.99) {
        return "";
    }
    return number_format($value, 2, ".", "");
}

/**
 * Parse + validate the exemption lines setting.
 * Each line is CODE | English label | Filipino label (Filipino optional).
 * Returns [normalizedText, optionsList, errors].
 */
function fee_exemptions_validate(string $raw): array {
    $errors = [];
    $options = [];
    $normalized = [];
    $seen = [];
    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
    foreach ($lines as $lineNo => $line) {
        $line = trim((string) $line);
        if ($line === "") {
            continue;
        }
        $parts = array_map("trim", explode("|", $line));
        if (count($parts) < 2 || count($parts) > 3) {
            $errors[] = "Exemption line " . ($lineNo + 1) . " must use CODE | English label | Filipino label.";
            continue;
        }
        $code = strtoupper($parts[0]);
        $en = $parts[1];
        $fil = isset($parts[2]) && $parts[2] !== "" ? $parts[2] : $en;
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,39}$/', $code)) {
            $errors[] = "Exemption code on line " . ($lineNo + 1) . " must be 1-40 letters, numbers, hyphens, or underscores.";
            continue;
        }
        if ($en === "") {
            $errors[] = "Exemption " . $code . " needs an English label.";
            continue;
        }
        if (mb_strlen($en) > 100 || mb_strlen($fil) > 100) {
            $errors[] = "Exemption labels for " . $code . " must be 100 characters or fewer.";
            continue;
        }
        if (isset($seen[$code])) {
            $errors[] = "Exemption code " . $code . " is listed more than once.";
            continue;
        }
        $seen[$code] = true;
        $options[] = ["code" => $code, "en" => $en, "fil" => $fil];
        $normalized[] = $code . "|" . $en . "|" . $fil;
    }
    if (count($options) > 30) {
        $errors[] = "Enter at most 30 exemption reasons.";
        $options = array_slice($options, 0, 30);
        $normalized = array_slice($normalized, 0, 30);
    }
    return [implode("\n", $normalized), $options, $errors];
}

/** Exemption options keyed by code from a settings array. */
function fee_exemptions_options(array $settings): array {
    [, $options] = fee_exemptions_validate((string) ($settings["fee_exemptions"] ?? ""));
    $map = [];
    foreach ($options as $option) {
        $map[$option["code"]] = $option;
    }
    return $map;
}

/** Per-document fee schedule from settings. */
function fee_schedule_for(array $settings, string $documentType): array {
    $names = fee_document_names();
    $label = trim((string) ($settings["fee_label_" . $documentType] ?? ""));
    if ($label === "") {
        $label = $names[$documentType] ?? "Barangay document";
    }
    $free = ((string) ($settings["fee_free_" . $documentType] ?? "0")) === "1";
    $amount = fee_amount_normalize((string) ($settings["fee_amount_" . $documentType] ?? "0.00"));
    if ($amount === "") {
        $amount = "0.00";
    }
    if ($free) {
        $amount = "0.00";
    }
    return [
        "document_type" => $documentType,
        "label" => $label,
        "amount" => $amount,
        "free" => $free,
    ];
}

function fee_format_money(string $amount): string {
    $normalized = fee_amount_normalize($amount);
    if ($normalized === "") {
        $normalized = "0.00";
    }
    return "PHP " . number_format((float) $normalized, 2);
}

/**
 * Validate staff fee/exemption/OR input for approval or release update.
 * Returns [clean values, errors]. Fee is forced to 0.00 when exempt.
 */
function fee_validate_assignment(array $input, array $settings, string $documentType): array {
    $errors = [];
    $schedule = fee_schedule_for($settings, $documentType);
    $exempt = !empty($input["fee_exempt"]) && (string) $input["fee_exempt"] !== "0";
    $code = "";
    $amount = "0.00";

    if ($exempt) {
        $code = strtoupper(trim((string) ($input["exemption_code"] ?? "")));
        $options = fee_exemptions_options($settings);
        if ($code === "") {
            $errors[] = "Select an exemption reason for a waived fee.";
        } elseif (mb_strlen($code) > 40) {
            $errors[] = "Exemption code must be 40 characters or fewer.";
        } elseif ($options && !isset($options[$code])) {
            $errors[] = "Select an exemption reason from the configured list.";
        }
    } else {
        $rawAmount = trim((string) ($input["fee_amount"] ?? ""));
        if ($rawAmount === "") {
            $rawAmount = $schedule["amount"];
        }
        $amount = fee_amount_normalize($rawAmount);
        if ($amount === "") {
            $errors[] = "Fee amount must be a number from 0.00 to 99999.99 with up to 2 decimals.";
            $amount = "0.00";
        }
    }

    $orNumber = (string) ($input["or_number"] ?? "");
    $orNumber = preg_replace('/[\x00-\x1F\x7F]/u', '', $orNumber);
    $orNumber = trim((string) $orNumber);
    if (mb_strlen($orNumber) > 40) {
        $errors[] = "OR number must be 40 characters or fewer.";
        $orNumber = mb_substr($orNumber, 0, 40);
    }

    return [[
        "fee_amount" => $amount,
        "fee_exempt" => $exempt ? 1 : 0,
        "exemption_code" => $exempt ? $code : "",
        "or_number" => $orNumber,
    ], $errors];
}

/**
 * Human-readable fee/exemption display for a request row.
 * Falls back to the configured schedule for pending requests without stored
 * fee fields (so residents see the expected fee before approval).
 * Returns exempt, amount, code, en, fil, log.
 */
function fee_request_display(array $row, array $settings = []): array {
    $exempt = (int) ($row["fee_exempt"] ?? 0) === 1;
    $storedAmount = $row["fee_amount"] ?? null;
    $hasStored = $storedAmount !== null && $storedAmount !== "";
    $docType = (string) ($row["document_type"] ?? "");
    $code = trim((string) ($row["exemption_code"] ?? ""));
    $or = trim((string) ($row["or_number"] ?? ""));

    if ($exempt) {
        $options = fee_exemptions_options($settings);
        $labelEn = $code !== "" ? ($options[$code]["en"] ?? $code) : "Exemption";
        $labelFil = $code !== "" ? ($options[$code]["fil"] ?? $code) : "Exemption";
        $suffix = $code !== "" ? " — " . $code : "";
        $en = "Waived (PHP 0.00): " . $labelEn . $suffix;
        $fil = "Libre (PHP 0.00): " . $labelFil . $suffix;
        return [
            "exempt" => true,
            "amount" => "0.00",
            "code" => $code,
            "en" => $en,
            "fil" => $fil,
            "log" => "fee waived" . ($code !== "" ? " (" . $code . ")" : ""),
        ];
    }

    if ($hasStored) {
        $amount = fee_amount_normalize((string) $storedAmount);
        if ($amount === "") {
            $amount = "0.00";
        }
        $isZero = $amount === "0.00";
        $money = fee_format_money($amount);
        return [
            "exempt" => false,
            "amount" => $amount,
            "code" => "",
            "en" => $isZero ? "Free (PHP 0.00)" : "Fee: " . $money,
            "fil" => $isZero ? "Libre (PHP 0.00)" : "Bayarin: " . $money,
            "log" => "fee " . $amount . ($or !== "" ? ", OR " . $or : ""),
        ];
    }

    if ($docType !== "" && $settings) {
        $status = strtolower(trim((string) ($row["status"] ?? "")));
        if ($status !== "" && $status !== "pending") {
            return [
                "exempt" => false,
                "amount" => "",
                "code" => "",
                "en" => "Fee: not recorded",
                "fil" => "Bayarin: hindi nakatala",
                "log" => "fee not recorded",
            ];
        }
        $schedule = fee_schedule_for($settings, $docType);
        $money = fee_format_money($schedule["amount"]);
        $en = $schedule["free"]
            ? "Free (PHP 0.00)"
            : "Fee: " . $money . " (assessed on approval)";
        $fil = $schedule["free"]
            ? "Libre (PHP 0.00)"
            : "Bayarin: " . $money . " (tinatasa sa approval)";
        return [
            "exempt" => false,
            "amount" => $schedule["free"] ? "0.00" : $schedule["amount"],
            "code" => "",
            "en" => $en,
            "fil" => $fil,
            "log" => "fee " . $schedule["amount"],
        ];
    }

    return ["exempt" => false, "amount" => "", "code" => "", "en" => "", "fil" => "", "log" => ""];
}

/** Short audit-log phrase for saved fee/exemption/OR values. */
function fee_audit_summary(array $values): string {
    $bits = [];
    if ((int) ($values["fee_exempt"] ?? 0) === 1) {
        $bits[] = "waived" . (trim((string) ($values["exemption_code"] ?? "")) !== ""
            ? " (" . trim((string) $values["exemption_code"]) . ")" : "");
    } else {
        $amount = fee_amount_normalize((string) ($values["fee_amount"] ?? "0"));
        $bits[] = "fee " . ($amount === "" ? "0.00" : $amount);
    }
    $or = trim((string) ($values["or_number"] ?? ""));
    if ($or !== "") {
        $bits[] = "OR " . $or;
    }
    return implode(", ", $bits);
}
