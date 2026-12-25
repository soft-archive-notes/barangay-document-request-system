<?php
// Barangay settings used by the optional settings page and certificate.
// Defaults match the original sample certificate so existing installs keep
// working even before the settings table exists.

require_once __DIR__ . "/schema.php";
require_once __DIR__ . "/fees.php";

/**
 * Default holiday closures from official Philippine proclamations.
 *
 * Regular holidays and special (non-working) days only:
 * - Proclamation No. 1006, s. 2025: rest of 2026 (from 2026-12-25 onward)
 * - Proclamation No. 1427, s. 2026: all of 2027
 *
 * EDSA People Power Revolution Anniversary (2027-02-25) is a special (working)
 * day and is intentionally excluded. Eid'l Fitr and Eid'l Adha are proclaimed
 * separately each year, so add those dates once announced. Kept as an editable
 * textarea in Barangay Settings.
 */
function official_ph_holidays_default(): string {
    return implode("\n", [
        "2026-12-25", // Christmas Day (regular)
        "2026-12-30", // Rizal Day (regular)
        "2026-12-31", // Last Day of the Year (special non-working)
        "2027-01-01", // New Year's Day (regular)
        "2027-02-06", // Chinese New Year (special non-working)
        "2027-03-25", // Maundy Thursday (regular)
        "2027-03-26", // Good Friday (regular)
        "2027-03-27", // Black Saturday (special non-working)
        "2027-04-09", // Araw ng Kagitingan (regular)
        "2027-05-01", // Labor Day (regular)
        "2027-06-12", // Independence Day (regular)
        "2027-08-21", // Ninoy Aquino Day (special non-working)
        "2027-08-30", // National Heroes Day (regular)
        "2027-11-01", // All Saints' Day (special non-working)
        "2027-11-02", // All Souls' Day (special non-working)
        "2027-11-30", // Bonifacio Day (regular)
        "2027-12-08", // Feast of the Immaculate Conception (special non-working)
        "2027-12-24", // Christmas Eve (special non-working)
        "2027-12-25", // Christmas Day (regular)
        "2027-12-30", // Rizal Day (regular)
        "2027-12-31", // Last Day of the Year (special non-working)
    ]);
}

function barangay_settings_defaults(): array {
    return [
        "barangay_name" => "Barangay Sample",
        "city" => "Sample City",
        "address_line" => "Barangay Sample, Sample City 0000, Philippines",
        "contact_numbers" => "000 - 000 - 0000; 000 - 000 - 0001",
        "motto" => "Serbisyo Para sa Lahat",
        "captain_name" => "Sample Punong Barangay",
        "council_members" => "SAMPLE MEMBER 1\nSAMPLE MEMBER 2\nSAMPLE MEMBER 3\nSAMPLE MEMBER 4\nSAMPLE MEMBER 5\nSAMPLE MEMBER 6\nSAMPLE MEMBER 7",
        "sk_chair_name" => "HON. SAMPLE SK CHAIRMAN",
        "secretary_name" => "SAMPLE SECRETARY",
        "treasurer_name" => "SAMPLE TREASURER",
        "watermark_enabled" => "1",
        // HTTPS address used in certificate QR codes. Defaults to the
        // current capstone demo URL; admins can override it in settings.
        "app_base_url" => "https://indigencyportal.infinityfreeapp.com",
        // Randomly named captain signature image under staff/signatures/.
        "captain_signature_file" => "",
        // Privacy notice version + effective date shown on privacy.php and
        // stored with each new request (RA 10173 consent record).
        "privacy_notice_version" => "1.0",
        "privacy_notice_effective" => "",
        // Optional feedback/survey form URL (JotForm, Google Forms, etc.).
        "survey_url" => "",
        // Citizen's Charter processing targets in working days per document.
        "processing_days_indigency" => "1",
        "processing_days_clearance" => "1",
        "processing_days_residency" => "1",
        "processing_days_business" => "2",
        "processing_days_good_moral" => "1",
        "processing_days_jobseeker" => "1",
        "processing_days_cedula" => "1",
        // Configurable fee schedule per document (amount in PHP, editable
        // label, and a free/no-fee flag). Defaults to 0.00 until the barangay
        // sets its own policy in Barangay Settings.
        "fee_label_indigency" => "Certificate of Indigency fee",
        "fee_label_clearance" => "Barangay Clearance fee",
        "fee_label_residency" => "Certificate of Residency fee",
        "fee_label_business" => "Business Clearance fee",
        "fee_label_good_moral" => "Certificate of Good Moral Character fee",
        "fee_label_jobseeker" => "First-Time Jobseeker Certification fee",
        "fee_label_cedula" => "Cedula Certification fee",
        "fee_amount_indigency" => "0.00",
        "fee_amount_clearance" => "0.00",
        "fee_amount_residency" => "0.00",
        "fee_amount_business" => "0.00",
        "fee_amount_good_moral" => "0.00",
        "fee_amount_jobseeker" => "0.00",
        "fee_amount_cedula" => "0.00",
        "fee_free_indigency" => "1",
        "fee_free_clearance" => "1",
        "fee_free_residency" => "1",
        "fee_free_business" => "1",
        "fee_free_good_moral" => "1",
        "fee_free_jobseeker" => "1",
        "fee_free_cedula" => "1",
        // Editable exemption reasons: CODE | English label | Filipino label.
        "fee_exemptions" => "RA11261|First-Time Jobseeker (RA 11261)|Unang Beses na Jobseeker (RA 11261)\nINDIGENT|Indigent resident|Mahirap na residente\nSENIOR|Senior Citizen|Senior Citizen\nPWD|Person with Disability (PWD)|May Kapansanan (PWD)\nOTHER|Other approved exemption|Iba pang aprubadong exemption",
        // Working days: 1 = Monday ... 7 = Sunday.
        "office_workdays" => "1,2,3,4,5",
        // One YYYY-MM-DD holiday closure per line (official PH holidays,
        // editable in Barangay Settings; Eid dates added once proclaimed).
        "office_holidays" => official_ph_holidays_default(),
        // QR verification expiry in days from the issue date (0 = never).
        "verification_valid_days" => "0",
        // Server-side HMAC key for signed QR links (auto-generated; 64 hex).
        "verification_hmac_key" => "",
        // Retention in days; 0 = keep forever.
        "request_retention_days" => "0",
        "log_retention_days" => "0",
        "verification_retention_days" => "0",
        // Internal: hash of the last audit row removed by a retention purge.
        "audit_chain_anchor" => "",
        // Internal: timestamp of the last admin database backup download.
        "last_backup_at" => "",
    ];
}

function settings_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    // Avoid no-op DDL inside transactions: CREATE TABLE implicitly commits in
    // MySQL/MariaDB even with IF NOT EXISTS. Only create when truly missing.
    $exists = false;
    try {
        $exists = $pdo->query("SHOW TABLES LIKE 'barangay_settings'")->fetchColumn() !== false;
    } catch (Throwable $e) {
        $exists = false;
    }
    if (!$exists) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS barangay_settings (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                setting_key VARCHAR(60) NOT NULL,
                setting_value TEXT NOT NULL,
                updated_by VARCHAR(50) NOT NULL DEFAULT '',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_settings_key (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
    $ready = true;
}

function setting_lines(string $text): array {
    $parts = preg_split('/\r\n|\r|\n/', $text) ?: [];
    $lines = [];
    foreach ($parts as $line) {
        $line = trim((string) $line);
        if ($line !== "") {
            $lines[] = $line;
        }
    }
    return array_values($lines);
}

function settings_validate_input(array $input): array {
    $clean = [];
    $errors = [];

    $textRules = [
        "barangay_name" => [true, 120, "Barangay name"],
        "city" => [true, 100, "City"],
        "address_line" => [true, 200, "Address line"],
        "contact_numbers" => [false, 150, "Contact numbers"],
        "motto" => [false, 80, "Motto"],
        "captain_name" => [true, 100, "Punong Barangay name"],
        "sk_chair_name" => [false, 100, "SK Chairman name"],
        "secretary_name" => [false, 100, "Barangay Secretary name"],
        "treasurer_name" => [false, 100, "Barangay Treasurer name"],
    ];
    foreach ($textRules as $key => [$required, $max, $label]) {
        $value = trim((string) ($input[$key] ?? ""));
        if ($required && $value === "") {
            $errors[] = $label . " is required.";
        } elseif (mb_strlen($value) > $max) {
            $errors[] = $label . " must be " . $max . " characters or fewer.";
        }
        $clean[$key] = $value;
    }

    $baseUrl = trim((string) ($input["app_base_url"] ?? ""));
    if ($baseUrl !== "") {
        $parts = filter_var($baseUrl, FILTER_VALIDATE_URL) ? parse_url($baseUrl) : false;
        if (mb_strlen($baseUrl) > 200) {
            $errors[] = "Official site URL must be 200 characters or fewer.";
        } elseif (!$parts || empty($parts["host"])
            || !preg_match('#^https://#i', $baseUrl)
            || isset($parts["user"]) || isset($parts["pass"])
            || isset($parts["query"]) || isset($parts["fragment"])) {
            $errors[] = "Official site URL must be a valid https:// address (for example https://your-site.example).";
        } else {
            $baseUrl = rtrim($baseUrl, "/");
        }
    }
    $clean["app_base_url"] = $baseUrl;

    $membersRaw = str_replace(["\r\n", "\r"], "\n", (string) ($input["council_members"] ?? ""));
    $members = setting_lines($membersRaw);
    if (count($members) > 20) {
        $errors[] = "Council members: enter at most 20 names (one per line).";
    }
    foreach ($members as $member) {
        if (mb_strlen($member) > 100) {
            $errors[] = "Each council member name must be 100 characters or fewer.";
            break;
        }
    }
    $clean["council_members"] = implode("\n", array_slice($members, 0, 20));
    if (mb_strlen($clean["council_members"]) > 2000) {
        $errors[] = "Council members list is too long.";
    }

    $watermark = ((string) ($input["watermark_enabled"] ?? "0")) === "1" ? "1" : "0";
    if ($watermark === "0" && empty($input["confirm_watermark"])) {
        $errors[] = "Confirm that the barangay has authorized disabling the SAMPLE - NOT VALID watermark.";
        $watermark = "1";
    }
    $clean["watermark_enabled"] = $watermark;

    // Privacy notice version + effective date (stored with each new request).
    $noticeVersion = trim((string) ($input["privacy_notice_version"] ?? "1.0"));
    if ($noticeVersion === "") {
        $noticeVersion = "1.0";
    }
    if (mb_strlen($noticeVersion) > 20) {
        $errors[] = "Privacy notice version must be 20 characters or fewer.";
    }
    $clean["privacy_notice_version"] = $noticeVersion;

    $noticeEffective = trim((string) ($input["privacy_notice_effective"] ?? ""));
    if ($noticeEffective !== "") {
        $effDate = DateTime::createFromFormat("!Y-m-d", $noticeEffective);
        if (!$effDate || $effDate->format("Y-m-d") !== $noticeEffective) {
            $errors[] = "Privacy notice effective date must be a valid date (YYYY-MM-DD).";
            $noticeEffective = "";
        }
    }
    $clean["privacy_notice_effective"] = $noticeEffective;

    // Optional feedback/survey link (JotForm, Google Forms, etc.).
    $surveyUrl = trim((string) ($input["survey_url"] ?? ""));
    if ($surveyUrl !== "") {
        $parts = filter_var($surveyUrl, FILTER_VALIDATE_URL) ? parse_url($surveyUrl) : false;
        if (mb_strlen($surveyUrl) > 300) {
            $errors[] = "Survey link must be 300 characters or fewer.";
        } elseif (!$parts || empty($parts["host"])
            || !preg_match('#^https://#i', $surveyUrl)
            || isset($parts["user"]) || isset($parts["pass"])) {
            $errors[] = "Survey link must be a valid https:// address (for example https://forms.gle/...).";
        }
    }
    $clean["survey_url"] = $surveyUrl;

    // Processing-time targets in working days (Citizen's Charter).
    $defaults = barangay_settings_defaults();
    foreach ($defaults as $key => $defaultVal) {
        if (strpos($key, "processing_days_") !== 0) {
            continue;
        }
        $rawDays = $input[$key] ?? $defaultVal;
        $rawDays = trim((string) $rawDays);
        if ($rawDays === "") {
            $rawDays = $defaultVal;
        }
        if (!preg_match('/^\d{1,2}$/', $rawDays) || (int) $rawDays > 30) {
            $errors[] = "Processing days must be a whole number from 0 to 30.";
            $rawDays = $defaultVal;
        }
        $clean[$key] = (string) (int) $rawDays;
    }

    // Fee schedule per document + editable exemption reasons.
    $feeDocLabels = fee_document_names();
    foreach (fee_document_keys() as $docKey) {
        $labelKey = "fee_label_" . $docKey;
        $amountKey = "fee_amount_" . $docKey;
        $freeKey = "fee_free_" . $docKey;
        $feeLabel = trim((string) ($input[$labelKey] ?? ($defaults[$labelKey] ?? "")));
        if ($feeLabel === "") {
            $feeLabel = $defaults[$labelKey] ?? ($feeDocLabels[$docKey] ?? "Document fee");
        }
        if (mb_strlen($feeLabel) > 80) {
            $errors[] = ($feeDocLabels[$docKey] ?? $docKey) . " fee label must be 80 characters or fewer.";
            $feeLabel = mb_substr($feeLabel, 0, 80);
        }
        $clean[$labelKey] = $feeLabel;

        $isFree = ((string) ($input[$freeKey] ?? "0")) === "1";
        $clean[$freeKey] = $isFree ? "1" : "0";
        if ($isFree) {
            $clean[$amountKey] = "0.00";
        } else {
            $rawAmount = trim((string) ($input[$amountKey] ?? ($defaults[$amountKey] ?? "0.00")));
            if ($rawAmount === "") {
                $rawAmount = ($defaults[$amountKey] ?? "0.00");
            }
            $amount = fee_amount_normalize($rawAmount);
            if ($amount === "") {
                $errors[] = ($feeDocLabels[$docKey] ?? $docKey) . " fee must be a number from 0.00 to 99999.99 with up to 2 decimals.";
                $amount = "0.00";
            }
            $clean[$amountKey] = $amount;
        }
    }
    $exemptRaw = (string) ($input["fee_exemptions"] ?? ($defaults["fee_exemptions"] ?? ""));
    [$exemptClean, , $exemptErrors] = fee_exemptions_validate($exemptRaw);
    foreach ($exemptErrors as $exemptError) {
        $errors[] = $exemptError;
    }
    $clean["fee_exemptions"] = $exemptClean;

    $workdaysRaw = $input["office_workdays"] ?? [1, 2, 3, 4, 5];
    if (!is_array($workdaysRaw)) {
        $workdaysRaw = explode(",", (string) $workdaysRaw);
    }
    $workdays = [];
    foreach ($workdaysRaw as $day) {
        $dayNum = (int) trim((string) $day);
        if ($dayNum >= 1 && $dayNum <= 7 && !in_array($dayNum, $workdays, true)) {
            $workdays[] = $dayNum;
        }
    }
    sort($workdays);
    if (!$workdays) {
        $errors[] = "Choose at least one working day.";
        $workdays = [1, 2, 3, 4, 5];
    }
    $clean["office_workdays"] = implode(",", $workdays);

    $holidaysRaw = str_replace(["\r\n", "\r"], "\n", (string) ($input["office_holidays"] ?? ""));
    $holidays = [];
    foreach (setting_lines($holidaysRaw) as $line) {
        $hDate = DateTime::createFromFormat("!Y-m-d", $line);
        if (!$hDate || $hDate->format("Y-m-d") !== $line) {
            $errors[] = "Holidays must use YYYY-MM-DD, one per line (invalid: " . $line . ").";
            break;
        }
        if (!in_array($line, $holidays, true)) {
            $holidays[] = $line;
        }
    }
    if (count($holidays) > 100) {
        $errors[] = "Enter at most 100 holiday dates.";
        $holidays = array_slice($holidays, 0, 100);
    }
    $clean["office_holidays"] = implode("\n", $holidays);

    // Verification expiry + retention windows (days). 0 means disabled/never.
    $dayLimits = [
        "verification_valid_days" => [3650, "QR verification validity"],
        "request_retention_days" => [3650, "Request retention"],
        "log_retention_days" => [3650, "Activity log retention"],
        "verification_retention_days" => [3650, "Verification tombstone retention"],
    ];
    foreach ($dayLimits as $key => [$max, $label]) {
        $raw = trim((string) ($input[$key] ?? "0"));
        if ($raw === "") {
            $raw = "0";
        }
        if (!preg_match('/^\d{1,4}$/', $raw) || (int) $raw > $max) {
            $errors[] = $label . " must be a whole number from 0 to " . $max . " days (0 = disabled).";
            $raw = "0";
        }
        $clean[$key] = (string) (int) $raw;
    }

    // The QR signing key is generated and preserved server-side, never set
    // from the settings form (rotating it would break already-printed QRs).
    $clean["verification_hmac_key"] = "";

    return [$clean, $errors];
}

function get_settings(PDO $pdo): array {
    $settings = barangay_settings_defaults();
    try {
        settings_table($pdo);
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM barangay_settings");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (string) ($row["setting_key"] ?? "");
            if (array_key_exists($key, $settings)) {
                $settings[$key] = (string) ($row["setting_value"] ?? "");
            }
        }
        $settings["watermark_enabled"] = $settings["watermark_enabled"] === "1" ? "1" : "0";
    } catch (Throwable $e) {
        error_log("Settings load failed: " . $e->getMessage());
    }
    return $settings;
}

function save_settings(PDO $pdo, array $clean, string $actor): void {
    settings_table($pdo);
    $defaults = barangay_settings_defaults();
    $actor = mb_substr(trim($actor), 0, 50);
    $stmt = $pdo->prepare(
        "INSERT INTO barangay_settings (setting_key, setting_value, updated_by)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)"
    );
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }
    try {
        foreach ($defaults as $key => $_) {
            if (array_key_exists($key, $clean)) {
                $stmt->execute([$key, (string) $clean[$key], $actor]);
            }
        }
        if ($ownTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
