<?php
// Unit checks that do not need a database connection.
require __DIR__ . "/../config/ratelimit.php";
require __DIR__ . "/../config/office.php";
require __DIR__ . "/../config/accounts.php";
require __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/fees.php";
require __DIR__ . "/../config/export.php";
require __DIR__ . "/../config/verification.php";
require __DIR__ . "/../config/requests.php";
require __DIR__ . "/../config/processing.php";
require __DIR__ . "/../config/audit.php";
require __DIR__ . "/../config/reports.php";
require __DIR__ . "/../config/profile.php";
require __DIR__ . "/../config/backup.php";
require __DIR__ . "/../config/release_log.php";
require __DIR__ . "/../config/certificate_render.php";

if (!function_exists("h")) {
    function h(?string $s): string {
        return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
    }
}

$failures = [];
function check(string $name, bool $ok): void {
    global $failures;
    if (!$ok) {
        $failures[] = $name;
        fwrite(STDERR, "FAIL: $name\n");
    } else {
        echo "ok: $name\n";
    }
}

// Rate limit key normalization.
check("rl_key is 40 hex characters", (bool) preg_match('/^[0-9a-f]{40}$/', rl_key("Example")));
check("rl_key is case-insensitive", rl_key("Example") === rl_key("example"));
check("rl_key trims nothing implicitly", rl_key(" example") !== rl_key("example"));

// IP selection: forwarded headers from untrusted clients are ignored.
$_SERVER["REMOTE_ADDR"] = "203.0.113.10";
$_SERVER["HTTP_CF_CONNECTING_IP"] = "198.51.100.20";
$_SERVER["HTTP_X_FORWARDED_FOR"] = "198.51.100.21, 10.0.0.1";
putenv("RL_TRUSTED_PROXIES");
check("untrusted client cannot spoof CF header", rl_ip() === "203.0.113.10");
check("untrusted client cannot spoof X-Forwarded-For", rl_ip() === "203.0.113.10");

// Cloudflare's own edge IP is allowed to supply CF-Connecting-IP.
$_SERVER["REMOTE_ADDR"] = "173.245.48.10";
check("Cloudflare edge uses CF-Connecting-IP", rl_ip() === "198.51.100.20");

// Explicitly configured trusted proxies may supply X-Forwarded-For.
$_SERVER["REMOTE_ADDR"] = "10.1.2.3";
unset($_SERVER["HTTP_CF_CONNECTING_IP"]);
putenv("RL_TRUSTED_PROXIES=10.0.0.0/8");
check("configured trusted proxy uses X-Forwarded-For", rl_ip() === "198.51.100.21");
putenv("RL_TRUSTED_PROXIES");

// CIDR helper checks.
check("IPv4 CIDR match", rl_ip_in_cidr("192.168.1.55", "192.168.1.0/24"));
check("IPv4 CIDR mismatch", !rl_ip_in_cidr("192.168.2.55", "192.168.1.0/24"));
check("IPv6 CIDR match", rl_ip_in_cidr("2606:4700:10::1", "2606:4700::/32"));
check("IPv6 CIDR mismatch", !rl_ip_in_cidr("2606:4701:10::1", "2606:4700::/32"));

// Office status whitelist.
check("office status open", normalize_office_status("OPEN") === "open");
check("office status limited", normalize_office_status(" limited ") === "limited");
check("office status closed", normalize_office_status("closed") === "closed");
check("office status rejects unknown values", normalize_office_status("maintenance") === "open");

// Password policy and username rules.
check("password rejects short values", password_policy_error("short123") !== null);
check("password rejects common values", password_policy_error("password123") !== null);
check("password rejects username reuse", password_policy_error("sampleuser", "sampleuser") !== null);
check("password rejects repeated character", password_policy_error("aaaaaaaaaaaa") !== null);
check("password rejects values over 72 bytes", password_policy_error(str_repeat("aB3", 25)) !== null);
check("password accepts long passphrase", password_policy_error("blue-carabao-7-sunrise", "admin") === null);
check("username accepts safe characters", valid_staff_username("staff_01.a-b"));
check("username rejects spaces and markup", !valid_staff_username("staff one") && !valid_staff_username("<script>"));
check("username rejects short names", !valid_staff_username("ab"));

// Settings validation (pure, no database needed).
$settingsInput = [
    "barangay_name" => "Barangay Sample",
    "city" => "Sample City",
    "address_line" => "Barangay Sample, Sample City 0000, Philippines",
    "contact_numbers" => "000 - 000 - 0000; 000 - 000 - 0001",
    "motto" => "Serbisyo Para sa Lahat",
    "captain_name" => "Sample Punong Barangay",
    "sk_chair_name" => "HON. SAMPLE SK CHAIRMAN",
    "secretary_name" => "SAMPLE SECRETARY",
    "treasurer_name" => "SAMPLE TREASURER",
    "council_members" => "Member One\n\nMember Two\n",
    "watermark_enabled" => "1",
];
[$cleanSettings, $settingsErrors] = settings_validate_input($settingsInput);
check("settings accept defaults", $settingsErrors === []);
check("settings trim council member lines", $cleanSettings["council_members"] === "Member One\nMember Two");
check("settings keep watermark enabled by default", $cleanSettings["watermark_enabled"] === "1");
[$cleanNoWatermark, $settingsErrors] = settings_validate_input(array_merge($settingsInput, ["watermark_enabled" => "0"]));
check("disabling watermark requires confirmation", $settingsErrors !== [] && $cleanNoWatermark["watermark_enabled"] === "1");
[$cleanNoWatermark, $settingsErrors] = settings_validate_input(array_merge($settingsInput, [
    "watermark_enabled" => "0",
    "confirm_watermark" => "1",
]));
check("confirmed watermark removal accepted", $settingsErrors === [] && $cleanNoWatermark["watermark_enabled"] === "0");
[$cleanMissing, $settingsErrors] = settings_validate_input(array_merge($settingsInput, ["barangay_name" => " "]));
check("settings require barangay name", $settingsErrors !== []);
$tooManyMembers = implode("\n", array_map(fn($i) => "Member $i", range(1, 21)));
[$cleanTooMany, $settingsErrors] = settings_validate_input(array_merge($settingsInput, ["council_members" => $tooManyMembers]));
check("settings reject more than 20 council members", $settingsErrors !== []);

// Privacy notice metadata, survey link, processing-time configuration.
check("privacy notice version defaults to 1.0", $cleanSettings["privacy_notice_version"] === "1.0");
check("survey link is optional and empty by default", $cleanSettings["survey_url"] === "");
$settingsSurveyOk = settings_validate_input(array_merge($settingsInput, ["survey_url" => "https://forms.gle/abc123?x=1"]));
check("settings accept https survey link with query", $settingsSurveyOk[1] === [] && $settingsSurveyOk[0]["survey_url"] === "https://forms.gle/abc123?x=1");
$settingsSurveyHttp = settings_validate_input(array_merge($settingsInput, ["survey_url" => "http://forms.gle/abc123"]));
check("settings require https survey link", $settingsSurveyHttp[1] !== []);
$settingsNoticeBad = settings_validate_input(array_merge($settingsInput, ["privacy_notice_effective" => "2026-13-40"]));
check("settings validate privacy effective date", $settingsNoticeBad[1] !== []);
$settingsProcBad = settings_validate_input(array_merge($settingsInput, ["processing_days_clearance" => "99"]));
check("settings reject processing days over 30", $settingsProcBad[1] !== []);
$settingsProcOk = settings_validate_input(array_merge($settingsInput, [
    "processing_days_clearance" => "0",
    "office_workdays" => ["1", "2", "3", "4", "5"],
    "office_holidays" => "2026-12-25\n2026-12-30",
]));
check("settings accept processing days, workdays, holidays", $settingsProcOk[1] === [] && $settingsProcOk[0]["processing_days_clearance"] === "0" && $settingsProcOk[0]["office_holidays"] === "2026-12-25\n2026-12-30");
$settingsHolidayBad = settings_validate_input(array_merge($settingsInput, ["office_holidays" => "Dec 25"]));
check("settings reject invalid holiday date", $settingsHolidayBad[1] !== []);
check("settings default QR validity and retention to 0 days", $cleanSettings["verification_valid_days"] === "0" && $cleanSettings["request_retention_days"] === "0" && $cleanSettings["log_retention_days"] === "0" && $cleanSettings["verification_retention_days"] === "0");
$settingsGroupBOk = settings_validate_input(array_merge($settingsInput, [
    "verification_valid_days" => "180",
    "request_retention_days" => "365",
    "log_retention_days" => "730",
    "verification_retention_days" => "3650",
    "verification_hmac_key" => str_repeat("a", 64),
]));
check("settings accept valid QR validity and retention windows", $settingsGroupBOk[1] === [] && $settingsGroupBOk[0]["verification_valid_days"] === "180" && $settingsGroupBOk[0]["log_retention_days"] === "730");
check("settings ignore posted QR signing key", $settingsGroupBOk[0]["verification_hmac_key"] === "");
$settingsRetentionBad = settings_validate_input(array_merge($settingsInput, ["request_retention_days" => "4000"]));
check("settings reject retention over 3650 days", $settingsRetentionBad[1] !== []);
$settingsRetentionNeg = settings_validate_input(array_merge($settingsInput, ["log_retention_days" => "-5"]));
check("settings reject negative retention days", $settingsRetentionNeg[1] !== []);

// S5 configurable fee schedule, exemptions, OR, and release helpers.
$feeDefaults = barangay_settings_defaults();
$allFeeDefaultsFree = true;
foreach (fee_document_keys() as $feeDocKey) {
    if (($feeDefaults["fee_free_" . $feeDocKey] ?? "") !== "1" || ($feeDefaults["fee_amount_" . $feeDocKey] ?? "") !== "0.00") {
        $allFeeDefaultsFree = false;
    }
}
check("fee defaults are zero and all documents free/editable", $allFeeDefaultsFree && str_contains((string) ($feeDefaults["fee_exemptions"] ?? ""), "RA11261"));
check("fee amount normalization accepts valid values", fee_amount_normalize("50") === "50.00" && fee_amount_normalize("1,234.5") === "1234.50" && fee_amount_normalize("0") === "0.00" && fee_amount_normalize("99999.99") === "99999.99");
check("fee amount normalization rejects invalid values", fee_amount_normalize("-1") === "" && fee_amount_normalize("1.234") === "" && fee_amount_normalize("abc") === "" && fee_amount_normalize("100000") === "");
[$feeExNormalized, $feeExOptions, $feeExErrors] = fee_exemptions_validate("RA11261 | First-Time Jobseeker | Unang Jobseeker\nSENIOR|Senior Citizen");
check("exemption parser normalizes lines and optional Filipino label", $feeExErrors === [] && count($feeExOptions) === 2 && $feeExOptions[0]["code"] === "RA11261" && $feeExOptions[1]["fil"] === "Senior Citizen" && str_contains($feeExNormalized, "RA11261|First-Time Jobseeker|Unang Jobseeker"));
[$feeExNormalized, $feeExOptions, $feeExErrors] = fee_exemptions_validate("SENIOR|Senior\nSENIOR|Again\nbad code|Label");
check("exemption parser rejects duplicate and malformed codes", count($feeExErrors) >= 2 && count($feeExOptions) === 1);
$feeSettingsInput = array_merge($settingsInput, [
    "fee_label_clearance" => "Barangay Clearance Fee",
    "fee_amount_clearance" => "75.50",
    "fee_label_indigency" => "Indigency Fee",
    "fee_amount_indigency" => "25",
    "fee_free_indigency" => "1",
    "fee_exemptions" => "SENIOR|Senior Citizen|Senior Citizen\nPWD|Person with Disability|May Kapansanan",
]);
[$cleanFees, $feeSettingsErrors] = settings_validate_input($feeSettingsInput);
check("settings accept custom fee schedule and exemptions", $feeSettingsErrors === [] && $cleanFees["fee_amount_clearance"] === "75.50" && $cleanFees["fee_free_indigency"] === "1" && $cleanFees["fee_amount_indigency"] === "0.00" && $cleanFees["fee_exemptions"] === "SENIOR|Senior Citizen|Senior Citizen\nPWD|Person with Disability|May Kapansanan");
[$cleanFeesBad, $feeSettingsErrors] = settings_validate_input(array_merge($settingsInput, ["fee_amount_clearance" => "-5"]));
check("settings reject invalid fee amount", $feeSettingsErrors !== []);
[$cleanFeesBad, $feeSettingsErrors] = settings_validate_input(array_merge($settingsInput, ["fee_exemptions" => "bad code|Label"]));
check("settings reject malformed exemption line", $feeSettingsErrors !== []);
$feeSchedule = fee_schedule_for($cleanFees, "clearance");
$feeFreeSchedule = fee_schedule_for($cleanFees, "indigency");
check("fee schedule reads custom amount and free flag", $feeSchedule["amount"] === "75.50" && $feeSchedule["label"] === "Barangay Clearance Fee" && !$feeSchedule["free"] && $feeFreeSchedule["free"] && $feeFreeSchedule["amount"] === "0.00");
[$feeAssignment, $feeErrors] = fee_validate_assignment(["fee_amount" => "75.5", "or_number" => " OR-100 "], $cleanFees, "clearance");
check("fee assignment accepts amount and optional OR", $feeErrors === [] && $feeAssignment["fee_amount"] === "75.50" && $feeAssignment["fee_exempt"] === 0 && $feeAssignment["or_number"] === "OR-100");
[$feeAssignment, $feeErrors] = fee_validate_assignment(["fee_exempt" => "1", "fee_amount" => "75.50", "exemption_code" => "senior", "or_number" => ""], $cleanFees, "clearance");
check("fee assignment waives amount to zero with valid code", $feeErrors === [] && $feeAssignment["fee_amount"] === "0.00" && $feeAssignment["fee_exempt"] === 1 && $feeAssignment["exemption_code"] === "SENIOR");
[$feeAssignment, $feeErrors] = fee_validate_assignment(["fee_exempt" => "1", "exemption_code" => ""], $cleanFees, "clearance");
check("fee assignment requires exemption code when waived", $feeErrors !== []);
[$feeAssignment, $feeErrors] = fee_validate_assignment(["fee_exempt" => "1", "exemption_code" => "UNKNOWN"], $cleanFees, "clearance");
check("fee assignment rejects unknown exemption code", $feeErrors !== []);
[$feeAssignment, $feeErrors] = fee_validate_assignment(["fee_amount" => "bad"], $cleanFees, "clearance");
check("fee assignment rejects invalid amount", $feeErrors !== []);
[$feeAssignment, $feeErrors] = fee_validate_assignment(["or_number" => str_repeat("1", 41)], $cleanFees, "clearance");
check("fee assignment rejects overlong OR number", $feeErrors !== []);
[$feeAssignment, $feeErrors] = fee_validate_assignment([], $cleanFees, "clearance");
check("fee assignment defaults blank amount from schedule", $feeErrors === [] && $feeAssignment["fee_amount"] === "75.50");
$feeDisplayApproved = fee_request_display(["document_type" => "clearance", "fee_amount" => "75.50", "fee_exempt" => 0, "or_number" => "OR-100"], $cleanFees);
check("fee display shows amount and OR in log", $feeDisplayApproved["en"] === "Fee: PHP 75.50" && $feeDisplayApproved["log"] === "fee 75.50, OR OR-100");
$feeDisplayWaived = fee_request_display(["document_type" => "clearance", "fee_amount" => "0.00", "fee_exempt" => 1, "exemption_code" => "SENIOR"], $cleanFees);
check("fee display shows waived PHP 0.00 and exemption", str_contains($feeDisplayWaived["en"], "Waived (PHP 0.00)") && str_contains($feeDisplayWaived["en"], "Senior Citizen") && str_contains($feeDisplayWaived["en"], "SENIOR"));
$feeDisplayZero = fee_request_display(["document_type" => "clearance", "fee_amount" => "0.00", "fee_exempt" => 0], $cleanFees);
check("fee display shows free PHP 0.00 for zero non-exempt", $feeDisplayZero["en"] === "Free (PHP 0.00)" && $feeDisplayZero["fil"] === "Libre (PHP 0.00)");
$feeDisplayPending = fee_request_display(["document_type" => "clearance"], $cleanFees);
check("fee display falls back to schedule for pending", str_contains($feeDisplayPending["en"], "PHP 75.50") && str_contains($feeDisplayPending["en"], "assessed on approval"));
$feeDisplayOldApproved = fee_request_display(["document_type" => "clearance", "status" => "approved"], $cleanFees);
check("fee display reports missing fee on legacy approved rows", str_contains($feeDisplayOldApproved["en"], "not recorded"));
check("fee audit summary", fee_audit_summary(["fee_exempt" => 1, "exemption_code" => "PWD", "or_number" => ""]) === "waived (PWD)" && fee_audit_summary(["fee_exempt" => 0, "fee_amount" => "50", "or_number" => "OR-2"]) === "fee 50.00, OR OR-2");

// Document verification helpers (pure, no database needed).
$codeA = verification_nonce_code();
$codeB = verification_nonce_code();
check("verification code is 64 lowercase hex characters", verification_code_is_valid($codeA));
check("verification codes are unique", $codeA !== $codeB);
check("verification rejects uppercase and short codes", !verification_code_is_valid(strtoupper($codeA)) && !verification_code_is_valid("abc123"));
$sampleRequest = [
    "request_number" => "IND-20261220-ABC123",
    "document_type" => "clearance",
    "first_name" => "Juan",
    "middle_name" => "Santos",
    "last_name" => "Dela Cruz",
    "sex" => "Male",
    "birthdate" => "1990-01-02",
    "address" => "Purok 1, Barangay Sample",
    "purpose" => "Employment",
    "details" => "",
    "processed_at" => "2026-12-20 09:30:00",
];
$fpA = verification_fingerprint($sampleRequest, "Sample Punong Barangay", $codeA, "Barangay Sample");
$fpB = verification_fingerprint($sampleRequest, "Sample Punong Barangay", $codeA, "Barangay Sample");
$fpTampered = verification_fingerprint(array_merge($sampleRequest, ["last_name" => "Other"]), "Sample Punong Barangay", $codeA, "Barangay Sample");
$fpSignatory = verification_fingerprint($sampleRequest, "HON. OTHER CAPTAIN", $codeA, "Barangay Sample");
$fpCode = verification_fingerprint($sampleRequest, "Sample Punong Barangay", $codeB, "Barangay Sample");
check("document fingerprint is 64 hex characters", (bool) preg_match('/^[a-f0-9]{64}$/', $fpA));
check("document fingerprint is deterministic", $fpA === $fpB);
check("document fingerprint changes when a field changes", $fpA !== $fpTampered);
check("document fingerprint changes with the signatory", $fpA !== $fpSignatory);
check("document fingerprint changes with the verification code", $fpA !== $fpCode);
check("short fingerprint is 16 uppercase chars", verification_fingerprint_short($fpA) === strtoupper(substr($fpA, 0, 16)));
$verifyUrl = verification_public_url("https://barangay.example/", $codeA);
check("verification URL uses canonical base and code", $verifyUrl === "https://barangay.example/verify.php?code=" . $codeA);
check("configured base URL wins over request host", verification_base_url(["app_base_url" => "https://official.example/"]) === "https://official.example");
$_SERVER["HTTP_HOST"] = "fallback.example";
$_SERVER["HTTPS"] = "on";
check("base URL falls back to HTTPS request host", verification_base_url(["app_base_url" => ""]) === "https://fallback.example");
check("signature filename pattern accepts generated names", verification_signature_file_valid("captain-0123456789abcdef.png") === "captain-0123456789abcdef.png");
check("signature filename pattern rejects traversal and scripts", verification_signature_file_valid("../captain-0123456789abcdef.png") === "" && verification_signature_file_valid("captain-0123456789abcdef.php") === "");
$hmacKey = str_repeat("ab", 32);
check("HMAC key accepts 64 hex chars only", verification_hmac_key(["verification_hmac_key" => $hmacKey]) === $hmacKey && verification_hmac_key(["verification_hmac_key" => "short"]) === "");
$sig = verification_signature($codeA, $hmacKey);
check("QR signature is 64 hex HMAC", (bool) preg_match('/^[a-f0-9]{64}$/', $sig));
check("QR signature verifies with matching key", verification_signature_ok($codeA, $sig, $hmacKey));
check("QR signature rejects tampered signature or wrong key", !verification_signature_ok($codeA, str_repeat("0", 64), $hmacKey) && !verification_signature_ok($codeA, $sig, str_repeat("cd", 32)));
check("legacy unsigned QR link without signature stays valid", verification_signature_ok($codeA, "", $hmacKey) && verification_signature_ok($codeA, "", ""));
$signedUrl = verification_signed_public_url("https://barangay.example/", $codeA, ["verification_hmac_key" => $hmacKey]);
check("signed QR URL adds HMAC signature", str_starts_with($signedUrl, $verifyUrl . "&sig=") && str_contains($signedUrl, $sig));
check("unsigned QR URL stays unsigned without key", verification_signed_public_url("https://barangay.example/", $codeA, ["verification_hmac_key" => ""]) === $verifyUrl);
check("verification masks holder name", verification_mask_name("Juan", "Dela Cruz") === "J. Dela Cruz" && verification_mask_name("Maria", "") === "M." && verification_mask_name("", "Santos") === "Santos");
$expiry = verification_expiry_date("2026-12-20 09:30:00", 30);
check("verification expiry counts days from issue date", $expiry === "2027-01-19");
check("verification expiry is null when disabled or zero date", verification_expiry_date("2026-12-20 09:30:00", 0) === null && verification_expiry_date("0000-00-00 00:00:00", 30) === null);
check("verification status valid before expiry", verification_status_from_row(["verification_expires_at" => "2027-01-19"], false, "2027-01-19") === "valid");
check("verification status expired after expiry", verification_status_from_row(["verification_expires_at" => "2026-12-31"], false, "2027-01-01") === "expired");
check("verification status revoked overrides expiry", verification_status_from_row(["verification_expires_at" => "2026-12-31", "verification_revoked_at" => "2026-12-21 10:00:00"], false, "2027-01-01") === "revoked");
check("verification status replaced overrides revoked", verification_status_from_row(["verification_revoked_at" => "2026-12-21 10:00:00"], true, "2027-01-01") === "replaced");

// Vendored QR encoder regression: version-15 High RS block entry was truncated
// in qrcodejs 1.0.0, which breaks long signed verification URLs.
$qrLib = (string) file_get_contents(__DIR__ . "/../assets/vendor/qrcode.min.js");
check("vendored QR RS table includes version-15 H blocks", str_contains($qrLib, "[11,36,12,7,37,13]") && !str_contains($qrLib, "[11,36,12]"));

// Audit hash chain helpers (pure, no database needed).
$auditEntry = ["staff_id" => 1, "username" => "admin", "action" => "approved", "request_number" => "IND-20261220-ABC123", "created_at" => "2026-12-20 09:30:00"];
$auditHashA = audit_entry_hash($auditEntry, "");
$auditHashB = audit_entry_hash($auditEntry, "");
check("audit entry hash is 64 hex and deterministic", (bool) preg_match('/^[a-f0-9]{64}$/', $auditHashA) && $auditHashA === $auditHashB);
check("audit entry hash links previous hash", audit_entry_hash($auditEntry, $auditHashA) !== $auditHashA);
check("audit entry hash changes with content", audit_entry_hash(array_merge($auditEntry, ["action" => "rejected"]), "") !== $auditHashA);
$settingsUrlOk = settings_validate_input(array_merge($settingsInput, ["app_base_url" => "https://barangay.example/"]));
check("settings accept https site URL and strip trailing slash", $settingsUrlOk[1] === [] && $settingsUrlOk[0]["app_base_url"] === "https://barangay.example");
$settingsUrlHttp = settings_validate_input(array_merge($settingsInput, ["app_base_url" => "http://barangay.example"]));
check("settings require https site URL", $settingsUrlHttp[1] !== []);
$settingsUrlBad = settings_validate_input(array_merge($settingsInput, ["app_base_url" => "https://user:pass@barangay.example/?x=1"]));
check("settings reject credentials or query in site URL", $settingsUrlBad[1] !== []);

// CSV formula-injection protection.
check("csv keeps normal text", csv_safe_cell("Juan Dela Cruz") === "Juan Dela Cruz");
check("csv neutralizes equals formulas", csv_safe_cell("=1+1") === "'=1+1");
check("csv neutralizes plus/minus/at formulas", csv_safe_cell("+cmd") === "'+cmd" && csv_safe_cell("-2+3") === "'-2+3" && csv_safe_cell("@SUM(A1)") === "'@SUM(A1)");
check("csv neutralizes formulas after whitespace", csv_safe_cell("  =cmd") === "'  =cmd");
check("csv keeps empty cells empty", csv_safe_cell("") === "");

// Shared request validation (public form + staff assisted encoding).
$validRequest = [
    "document_type" => "clearance",
    "purpose" => "Employment",
    "first" => "Juan",
    "middle" => "N/A",
    "last" => "Dela Cruz",
    "sex" => "Male",
    "birthdate" => "1990-01-02",
    "address" => "Purok 1, Barangay Sample",
    "details" => "",
    "consent" => "1",
];
[$reqData, $reqErrors] = request_validate($validRequest, true);
check("request validation accepts a valid request", $reqErrors === []);
check("request validation normalizes N/A middle name", $reqData["middle"] === "");
check("request validation computes age", $reqData["age"] !== null && $reqData["age"] >= 18);
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, ["consent" => ""]), true);
check("request validation requires consent", isset($reqErrors["consent"]));
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, ["birthdate" => date("Y-m-d", strtotime("-10 years"))]), true);
check("request validation rejects underage requests", isset($reqErrors["birthdate"]));
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, ["document_type" => "business", "purpose" => "Business permit", "details" => ""]), true);
check("request validation requires business details", isset($reqErrors["details"]));
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, ["purpose" => "Other", "details" => ""]), true);
check("request validation requires Other details", isset($reqErrors["details"]));
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, ["purpose" => "Not allowed"]), true);
check("request validation rejects purpose not allowed for document", isset($reqErrors["purpose"]));
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, ["sex" => "X"]), true);
check("request validation rejects invalid sex", isset($reqErrors["sex"]));
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, ["first" => str_repeat("a", 101)]), true);
check("request validation rejects overlong fields", isset($reqErrors["form"]));

// Minor applicants (15-17) with parent/guardian consent.
function test_birthdate_for_age(int $years): string {
    return (new DateTimeImmutable("today"))->modify("-" . $years . " years")->format("Y-m-d");
}
$minorAges = request_min_ages();
check(
    "request min age matrix matches 15+ and 18+ policy",
    ($minorAges["indigency"] ?? 0) === 15
        && ($minorAges["residency"] ?? 0) === 15
        && ($minorAges["good_moral"] ?? 0) === 15
        && ($minorAges["jobseeker"] ?? 0) === 15
        && ($minorAges["clearance"] ?? 0) === 18
        && ($minorAges["business"] ?? 0) === 18
        && ($minorAges["cedula"] ?? 0) === 18
);
check(
    "clearance min age is 15 only for first-time jobseeking (Employment)",
    request_min_age("clearance", "Employment") === 15
        && request_min_age("clearance", "Travel") === 18
        && request_min_age("indigency", "School / scholarship") === 15
        && request_min_age("business", "Business permit") === 18
);
$guardianRequest = [
    "guardian_name" => "Maria Dela Cruz",
    "guardian_relationship" => "Mother",
    "guardian_contact" => "09171234567",
    "guardian_consent" => "1",
];
$minorBase = array_merge($validRequest, [
    "document_type" => "indigency",
    "purpose" => "School / scholarship",
    "birthdate" => test_birthdate_for_age(15),
], $guardianRequest);
[$reqData, $reqErrors] = request_validate($minorBase, true);
check(
    "minor indigency with guardian and consent validates",
    $reqErrors === []
        && $reqData["guardian_name"] === "Maria Dela Cruz"
        && $reqData["guardian_relationship"] === "Mother"
        && $reqData["guardian_contact"] === "09171234567"
        && $reqData["guardian_consent"] === true
);
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, [
    "guardian_name" => "", "guardian_relationship" => "", "guardian_contact" => "", "guardian_consent" => "",
]), true);
check(
    "minor requires guardian name, relationship, contact, and consent",
    isset($reqErrors["guardian_name"], $reqErrors["guardian_relationship"], $reqErrors["guardian_contact"], $reqErrors["guardian_consent"])
);
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, ["guardian_consent" => ""]), true);
check("minor requires guardian consent", isset($reqErrors["guardian_consent"]) && !isset($reqErrors["guardian_name"]));
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, [
    "document_type" => "clearance", "purpose" => "Employment",
]), true);
check("15-17 clearance for Employment allowed with guardian", $reqErrors === []);
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, [
    "document_type" => "clearance", "purpose" => "Travel",
]), true);
check("15-17 clearance for non-employment purpose rejected", isset($reqErrors["birthdate"]));
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, [
    "document_type" => "business", "purpose" => "Business permit", "details" => "Sari-sari store",
]), true);
check("15-17 business request rejected", isset($reqErrors["birthdate"]));
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, [
    "document_type" => "cedula", "purpose" => "Government transaction",
]), true);
check("15-17 cedula request rejected", isset($reqErrors["birthdate"]));
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, ["birthdate" => test_birthdate_for_age(14)]), true);
check("14-year-old indigency request rejected", isset($reqErrors["birthdate"]));
foreach ([
    ["jobseeker", "Employment"],
    ["good_moral", "School / scholarship"],
    ["residency", "School / scholarship"],
] as [$minorDoc, $minorPurpose]) {
    [$reqData, $reqErrors] = request_validate(array_merge($minorBase, [
        "document_type" => $minorDoc, "purpose" => $minorPurpose,
    ]), true);
    check("15-year-old $minorDoc request allowed with guardian", $reqErrors === []);
}
[$reqData, $reqErrors] = request_validate(array_merge($validRequest, [
    "document_type" => "business", "purpose" => "Business permit", "details" => "Sari-sari store",
    "birthdate" => test_birthdate_for_age(18),
], $guardianRequest), true);
check(
    "adult requests ignore stray guardian data",
    $reqErrors === []
        && $reqData["guardian_name"] === ""
        && $reqData["guardian_relationship"] === ""
        && $reqData["guardian_contact"] === ""
        && $reqData["guardian_consent"] === false
);
[$reqData, $reqErrors] = request_validate(array_merge($minorBase, ["guardian_name" => str_repeat("a", 101)]), true);
check("minor guardian fields reject overlong values", isset($reqErrors["form"]));

// Citizen's Charter processing-time targets.
$procDefaults = barangay_settings_defaults();
check("processing days default per document", processing_days_for($procDefaults, "business") === 2 && processing_days_for($procDefaults, "indigency") === 1);
check("target date skips weekend (Friday + 1 = Monday)", processing_target_date($procDefaults, "2026-12-18 09:00:00", "clearance") === "2026-12-21");
check("target date counts working days (Thursday + 2 = Monday)", processing_target_date($procDefaults, "2026-12-17 09:00:00", "business") === "2026-12-21");
$procHoliday = array_merge($procDefaults, ["office_holidays" => "2026-12-25"]);
check("target date skips holiday closures", processing_target_date($procHoliday, "2026-12-24 09:00:00", "clearance") === "2026-12-28");
$procZero = array_merge($procDefaults, ["processing_days_clearance" => "0"]);
check("zero processing days targets same day", processing_target_date($procZero, "2026-12-24 09:00:00", "clearance") === "2026-12-24");
check("overdue pending request detected", processing_is_overdue($procDefaults, "2020-01-02 09:00:00", "clearance", "pending"));
check("approved request is never overdue", !processing_is_overdue($procDefaults, "2020-01-02 09:00:00", "clearance", "approved"));
check("processing label singular/plural", processing_days_label(1)[0] === "within 1 working day" && processing_days_label(2)[1] === "sa loob ng 2 araw ng trabaho");

// Official Philippine holiday defaults (Proclamation 1006 rest of 2026 + 1427 for 2027).
$holidayDefaults = official_ph_holidays_default();
$holidayDates = array_values(array_filter(explode("\n", $holidayDefaults), fn($d) => $d !== ""));
$holidayDatesValid = true;
foreach ($holidayDates as $hDate) {
    $parsed = DateTime::createFromFormat("!Y-m-d", $hDate);
    if (!$parsed || $parsed->format("Y-m-d") !== $hDate) {
        $holidayDatesValid = false;
    }
}
check("default holiday list has 21 official dates and no duplicates", count($holidayDates) === 21 && count(array_unique($holidayDates)) === 21 && $holidayDatesValid);
check(
    "default holidays include rest of 2026 and 2027 regular/special non-working days",
    array_slice($holidayDates, 0, 3) === ["2026-12-25", "2026-12-30", "2026-12-31"]
        && in_array("2027-01-01", $holidayDates, true)
        && in_array("2027-02-06", $holidayDates, true)
        && in_array("2027-03-25", $holidayDates, true)
        && in_array("2027-03-26", $holidayDates, true)
        && in_array("2027-03-27", $holidayDates, true)
        && in_array("2027-04-09", $holidayDates, true)
        && in_array("2027-05-01", $holidayDates, true)
        && in_array("2027-06-12", $holidayDates, true)
        && in_array("2027-08-21", $holidayDates, true)
        && in_array("2027-08-30", $holidayDates, true)
        && in_array("2027-11-01", $holidayDates, true)
        && in_array("2027-11-02", $holidayDates, true)
        && in_array("2027-11-30", $holidayDates, true)
        && in_array("2027-12-08", $holidayDates, true)
        && in_array("2027-12-24", $holidayDates, true)
        && in_array("2027-12-25", $holidayDates, true)
        && in_array("2027-12-30", $holidayDates, true)
        && in_array("2027-12-31", $holidayDates, true)
);
check("default holidays exclude EDSA special working day", !in_array("2027-02-25", $holidayDates, true));
$settingsOfficialHolidays = settings_validate_input(array_merge($settingsInput, ["office_holidays" => $holidayDefaults]));
check("default holiday list validates in settings", $settingsOfficialHolidays[1] === [] && $settingsOfficialHolidays[0]["office_holidays"] === $holidayDefaults);
check("target date skips 2026 year-end holidays to 2027", processing_target_date($procDefaults, "2026-12-29 09:00:00", "clearance") === "2027-01-04");
check("target date skips Christmas Eve/Day 2027", processing_target_date($procDefaults, "2027-12-23 09:00:00", "clearance") === "2027-12-27");
check("target date skips New Year 2027", processing_target_date($procDefaults, "2027-12-31 09:00:00", "clearance") === "2028-01-03");

// Monthly report helpers.
$decBounds = report_month_bounds("2026-12");
check("report month bounds valid", $decBounds !== null && $decBounds["start"] === "2026-12-01 00:00:00" && $decBounds["end"] === "2027-01-01 00:00:00" && $decBounds["end_date"] === "2026-12-31" && $decBounds["label"] === "December 2026");
check("report month rejects invalid values", report_month_bounds("2026-13") === null && report_month_bounds("2026-00") === null && report_month_bounds("26-12") === null && report_month_bounds("2026-12-01") === null);
check("report shift month across year boundaries", report_shift_month("2026-01", -1) === "2025-12" && report_shift_month("2026-12", 1) === "2027-01");
check("report age on date", report_age_on("1966-12-20", "2026-12-19") === 59 && report_age_on("1966-12-20", "2026-12-20") === 60);
check("report age rejects invalid or future birthdates", report_age_on("0000-00-00", "2026-12-20") === null && report_age_on("2027-01-01", "2026-12-20") === null && report_age_on("", "2026-12-20") === null);
check("report turnaround hours", report_turnaround_hours("2026-12-20 09:00:00", "2026-12-21 09:00:00") === 24.0);
check("report turnaround rejects missing/negative", report_turnaround_hours("", "2026-12-21 09:00:00") === null && report_turnaround_hours("2026-12-21 09:00:00", "2026-12-20 09:00:00") === null);
check("report format hours", report_format_hours(1.0) === "1 hour" && report_format_hours(24.0) === "1 day" && report_format_hours(null) === "—");
check("report small cell suppression", report_suppressed(0) === false && report_suppressed(1) === true && report_suppressed(4) === true && report_suppressed(5) === false);
check("report cell/CSV formatting", report_cell(0) === "0" && report_cell(3) === "Fewer than 5 (suppressed)" && report_cell(7) === "7" && report_csv_cell(4) === "<5 (suppressed)");
check("report percent hides suppressed cells", report_percent(3, 100) === null && report_percent(25, 100) === 25.0 && report_percent(0, 0) === null && report_percent(0, 10) === 0.0);
check("report percent text", report_percent_text(25.0) === "25.0%" && report_percent_text(null) === "—");
check("report source labels", report_source_label("online") === "Online" && report_source_label("walk_in") === "Walk-in / assisted" && report_source_label("x") === "Unknown");
$rangeOk = report_date_range("2026-12-01", "2026-12-31");
check("report date range valid", $rangeOk !== null && $rangeOk["start"] === "2026-12-01 00:00:00" && $rangeOk["end"] === "2027-01-01 00:00:00");
check("report date range rejects invalid/reversed/too long", report_date_range("2026-12-31", "2026-12-01") === null && report_date_range("2026-02-30", "2026-03-01") === null && report_date_range("2025-01-01", "2026-12-31") === null);

// S6 white-label profile export/import.
$profileSettings = array_merge(barangay_settings_defaults(), [
    "barangay_name" => "Barangay Masagana",
    "city" => "Lungsod ng Halimbawa",
    "watermark_enabled" => "0",
    "verification_hmac_key" => str_repeat("ab", 32),
    "audit_chain_anchor" => str_repeat("cd", 32),
    "captain_signature_file" => "captain-0123456789abcdef.png",
    "last_backup_at" => "2026-12-23 10:00:00",
]);
$profileData = profile_export_data($profileSettings, "2026-12-23T10:00:00+08:00");
check("profile export envelope", $profileData["format"] === "barangay-portal-profile" && $profileData["version"] === 1 && $profileData["generated_at"] === "2026-12-23T10:00:00+08:00");
check("profile export includes public settings", $profileData["settings"]["barangay_name"] === "Barangay Masagana" && $profileData["settings"]["watermark_enabled"] === "0" && array_key_exists("fee_exemptions", $profileData["settings"]) && array_key_exists("fee_amount_clearance", $profileData["settings"]));
check(
    "profile export excludes secrets and internal settings",
    !array_key_exists("verification_hmac_key", $profileData["settings"])
        && !array_key_exists("audit_chain_anchor", $profileData["settings"])
        && !array_key_exists("captain_signature_file", $profileData["settings"])
        && !array_key_exists("last_backup_at", $profileData["settings"])
);
$profileJson = profile_export_json($profileSettings, "2026-12-23T10:00:00+08:00");
[$roundTripProfile, $roundTripErrors] = profile_import_parse($profileJson);
check("profile JSON round-trips public settings", $roundTripErrors === [] && $roundTripProfile !== null && $roundTripProfile["barangay_name"] === "Barangay Masagana" && $roundTripProfile["watermark_enabled"] === "0");
check(
    "profile import ignores internal keys even if present",
    !array_key_exists("verification_hmac_key", $roundTripProfile ?? [])
        && !array_key_exists("audit_chain_anchor", $roundTripProfile ?? [])
        && !array_key_exists("captain_signature_file", $roundTripProfile ?? [])
        && !array_key_exists("last_backup_at", $roundTripProfile ?? [])
);
[$validatedProfile, $profileErrors] = profile_import_validate($profileJson);
check("profile validation accepts exported profile", $profileErrors === [] && $validatedProfile["barangay_name"] === "Barangay Masagana" && $validatedProfile["watermark_enabled"] === "0");
check(
    "profile validation never returns secret keys",
    !array_key_exists("verification_hmac_key", $validatedProfile)
        && !array_key_exists("audit_chain_anchor", $validatedProfile)
        && !array_key_exists("captain_signature_file", $validatedProfile)
        && !array_key_exists("last_backup_at", $validatedProfile)
);
[$partialProfile, $profileErrors] = profile_import_validate('{"format":"barangay-portal-profile","version":1,"settings":{"barangay_name":"Barangay B","verification_hmac_key":"' . str_repeat("ef", 32) . '"}}');
check("partial profile imports public field, fills defaults, drops secret", $profileErrors === [] && $partialProfile["barangay_name"] === "Barangay B" && $partialProfile["city"] === "Sample City" && !array_key_exists("verification_hmac_key", $partialProfile));
[$badProfile, $profileErrors] = profile_import_parse('{"format":"other","version":1,"settings":{}}');
check("profile parser rejects wrong envelope format", $badProfile === null && $profileErrors !== []);
[$badProfile, $profileErrors] = profile_import_parse('{not json');
check("profile parser rejects invalid JSON", $badProfile === null && $profileErrors !== []);
[$badProfile, $profileErrors] = profile_import_validate('{"format":"barangay-portal-profile","version":1,"settings":{"barangay_name":""}}');
check("profile validation rejects invalid public settings", $badProfile === [] && $profileErrors !== []);

// S6 database backup helpers.
check("backup identifier quoting escapes backticks", backup_quote_identifier("weird`name") === "`weird``name`");
check("backup string escaping covers quotes, slashes, newlines", backup_sql_string("O'Brien\\path\nline") === "'O\\'Brien\\\\path\\nline'");
check("backup SQL literals handle null and booleans", backup_sql_literal(null) === "NULL" && backup_sql_literal(true) === "1" && backup_sql_literal(false) === "0" && backup_sql_literal("x") === "'x'");
$insertSql = backup_insert_statement("requests", ["id", "name"], ["(1, 'Juan')", "(2, 'Maria')"]);
check("backup insert statement batches rows", str_starts_with($insertSql, "INSERT INTO `requests` (`id`, `name`) VALUES\n  (1, 'Juan'),\n  (2, 'Maria');"));
check("backup age counts days and handles missing/invalid", backup_age_days("2026-12-20 10:00:00", "2026-12-23 10:00:00") === 3 && backup_age_days("", "2026-12-23 10:00:00") === null && backup_age_days("not-a-date", "2026-12-23 10:00:00") === null);
$backupFresh = backup_status("2026-12-23 09:00:00", "2026-12-23 10:00:00");
$backupDue = backup_status("2026-12-14 10:00:00", "2026-12-23 10:00:00");
$backupNone = backup_status("", "2026-12-23 10:00:00");
check("backup reminder status thresholds", $backupFresh["due"] === false && $backupFresh["label"] === "Today" && $backupFresh["age_days"] === 0);
check("backup reminder flags over 7 days", $backupDue["due"] === true && $backupDue["age_days"] === 9 && $backupNone["due"] === true && $backupNone["age_days"] === null);

// S6 printable daily release log helpers.
check("release log date validation", release_log_date_valid("2026-12-23") && release_log_date_valid("2028-02-29") && !release_log_date_valid("2026-02-29") && !release_log_date_valid("26-12-23") && !release_log_date_valid("2026-13-01"));
$releaseBounds = release_log_day_bounds("2026-12-23");
check("release log day bounds in Manila", $releaseBounds !== null && $releaseBounds["start"] === "2026-12-23 00:00:00" && $releaseBounds["end"] === "2026-12-24 00:00:00" && $releaseBounds["label"] === "December 23, 2026" && $releaseBounds["weekday"] === "Wednesday");
check("release log date bounds reject invalid dates", release_log_day_bounds("2026-02-30") === null);
check("release log date shift crosses month/year and leap day", release_log_shift_date("2026-12-31", 1) === "2027-01-01" && release_log_shift_date("2027-01-01", -1) === "2026-12-31" && release_log_shift_date("2028-02-28", 1) === "2028-02-29");

// QR sizing / logo cache-bust regressions.
$certificateSource = (string) file_get_contents(__DIR__ . "/../staff/certificate.php");
check("certificate QR uses larger low-density canvas", str_contains($certificateSource, "width: 600") && str_contains($certificateSource, "CorrectLevel.L") && str_contains($certificateSource, "width: 1.55in"));
check("certificate sheet auto-scales to fit one printed page", str_contains($certificateSource, 'class="sheet"') && str_contains($certificateSource, "function fitCertificate") && str_contains($certificateSource, "beforeprint"));
$editCertSource = (string) file_get_contents(__DIR__ . "/../staff/edit-certificate.php");
check("edit certificate preview loads QR script and sheet styles", str_contains($editCertSource, "qrcode.min.js?v=3") && str_contains($editCertSource, ".cert-sheet"));
check("edit certificate preview matches compact print spacing", str_contains($editCertSource, ".cert-sheet section p { margin: 0 0 8px; }") && str_contains($editCertSource, "margin-top: .42in"));
$logoHtml = certificate_logo("seal.png", "Barangay seal", __DIR__ . "/../staff");
check("certificate logo URL is cache-busted", str_contains($logoHtml, 'src="seal.png?v=') && str_contains($logoHtml, 'alt="Barangay seal"'));
$missingLogo = certificate_logo("missing.png", "Barangay <seal>", __DIR__ . "/../staff");
check("missing certificate logo falls back to escaped label", str_contains($missingLogo, 'class="logo empty"') && str_contains($missingLogo, "Barangay &lt;seal&gt;"));
$minorRow = [
    "first_name" => "Ana", "middle_name" => "", "last_name" => "Dela Cruz",
    "sex" => "Female", "birthdate" => test_birthdate_for_age(15),
    "address" => "Purok 1, Barangay Sample, Sample City",
    "document_type" => "indigency", "purpose" => "School / scholarship", "details" => "",
    "status" => "approved", "request_number" => "IND-TEST-000001",
    "processed_at" => "2026-12-26 09:00:00",
    "guardian_name" => "Maria Dela Cruz", "guardian_relationship" => "Mother",
    "guardian_contact" => "09171234567", "guardian_consent_at" => "2026-12-26 09:00:00",
];
$minorAge = (new DateTime($minorRow["birthdate"]))->diff(new DateTime("today"))->y;
$minorCertHtml = render_certificate_body($minorRow, $procDefaults, __DIR__ . "/../staff");
check(
    "certificate prints actual age for minor indigency",
    str_contains($minorCertHtml, $minorAge . " years old, born on")
        && !str_contains($minorCertHtml, "of legal age")
);
check(
    "certificate omits guardian line",
    !str_contains($minorCertHtml, "Parent/Guardian") && !str_contains($minorCertHtml, "Maria Dela Cruz")
);

// Cache headers, asset versioning, and low-priority hardening.
$htaccess = (string) file_get_contents(__DIR__ . "/../.htaccess");
check("htaccess revalidates HTML/PHP and caps asset caching", str_contains($htaccess, 'FilesMatch "(?i)\.(html?|php)$"') && str_contains($htaccess, 'Cache-Control "no-store, no-cache, must-revalidate, max-age=0"') && str_contains($htaccess, 'Cache-Control "public, max-age=604800"') && str_contains($htaccess, "RewriteRule ^\\.kilo(/|$) - [F,L]"));
$indexSource = (string) file_get_contents(__DIR__ . "/../index.html");
check("homepage loads versioned CSS/JS assets", str_contains($indexSource, "assets/portal.css?v=20261225") && str_contains($indexSource, "assets/portal.js?v=20261225") && str_contains($indexSource, "assets/vendor/qrcode.min.js?v=20261225"));
$trackSource = (string) file_get_contents(__DIR__ . "/../track.php");
check("track page loads versioned assets and is noindex", str_contains($trackSource, "assets/portal.css?v=20261225") && str_contains($trackSource, "assets/portal.js?v=20261225") && str_contains($trackSource, '<meta name="robots" content="noindex, nofollow">') && str_contains($trackSource, 'header("X-Robots-Tag: noindex, nofollow")'));
check("flyer and claim stub load versioned QR script", str_contains((string) file_get_contents(__DIR__ . "/../flyer.php"), "qrcode.min.js?v=20261225") && str_contains((string) file_get_contents(__DIR__ . "/../staff/claim-stub.php"), "qrcode.min.js?v=20261225"));
check("dashboard scanner loads versioned QR library", str_contains((string) file_get_contents(__DIR__ . "/../staff/dashboard.php"), "html5-qrcode.min.js?v=20261225"));
$authSource = (string) file_get_contents(__DIR__ . "/../staff/auth.php");
check("staff auth helper denies direct requests", str_starts_with(ltrim(substr($authSource, 5)), "// Include-only helper") && str_contains($authSource, "SCRIPT_FILENAME") && str_contains($authSource, "http_response_code(404)"));
$favicon = (string) file_get_contents(__DIR__ . "/../favicon.ico");
check("root favicon exists and is a valid ICO container", str_starts_with($favicon, "\x00\x00\x01\x00") && str_contains(substr($favicon, 22, 8), "\x89PNG\r\n\x1a\n"));
check("homepage references favicon", str_contains($indexSource, '<link rel="icon" href="favicon.ico" />'));
$newRequestSource = (string) file_get_contents(__DIR__ . "/../staff/new-request.php");
check(
    "minor flow: homepage serves guardian section, consent wording, and server min ages",
    str_contains($indexSource, 'id="guardian-section"')
        && str_contains($indexSource, 'lastPortalInfo.min_ages')
        && str_contains($indexSource, "I am the parent/guardian of the applicant and I consent to this request and the use of the information given for processing it.")
);
check(
    "minor flow: staff form captures guardian details and consent",
    str_contains($newRequestSource, 'name="guardian_name"')
        && str_contains($newRequestSource, 'name="guardian_relationship"')
        && str_contains($newRequestSource, 'name="guardian_contact"')
        && str_contains($newRequestSource, 'name="guardian_consent"')
);
$upgradeSource = (string) file_get_contents(__DIR__ . "/../staff/db-upgrade.php");
check(
    "minor flow: database upgrade includes guardian columns",
    str_contains($upgradeSource, '"guardian_name"')
        && str_contains($upgradeSource, '"guardian_relationship"')
        && str_contains($upgradeSource, '"guardian_contact"')
        && str_contains($upgradeSource, '"guardian_consent_at"')
);
check(
    "minor flow: portal info exposes min ages and clearance employment age",
    str_contains((string) file_get_contents(__DIR__ . "/../api/portal-info.php"), '"min_ages" => request_min_ages()')
        && str_contains((string) file_get_contents(__DIR__ . "/../api/portal-info.php"), 'request_min_age("clearance", "Employment")')
);

if ($failures) {
    fwrite(STDERR, count($failures) . " check(s) failed.\n");
    exit(1);
}
echo "All unit checks passed.\n";
