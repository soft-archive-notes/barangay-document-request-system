<?php
// Unit checks that do not need a database connection.
require __DIR__ . "/../config/ratelimit.php";
require __DIR__ . "/../config/office.php";
require __DIR__ . "/../config/accounts.php";
require __DIR__ . "/../config/settings.php";
require __DIR__ . "/../config/export.php";
require __DIR__ . "/../config/document.php";
require __DIR__ . "/../config/rejection.php";
require __DIR__ . "/../config/verification.php";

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
    "barangay_name" => "Barangay Estefania",
    "city" => "Bacolod City",
    "address_line" => "Barangay Estefania, Bacolod City 6100, Philippines",
    "contact_numbers" => "034 - 433 - 5108",
    "motto" => "ASENSO ESTEFANIA!",
    "captain_name" => "HON. JUAN DELA CRUZ",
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
[$cleanUrlSettings, $settingsErrors] = settings_validate_input(array_merge($settingsInput, [
    "app_base_url" => "https://barangay.example/",
    "verification_hmac_key" => str_repeat("b", 64),
]));
check("settings accept canonical HTTPS verification URL", $settingsErrors === [] && $cleanUrlSettings["app_base_url"] === "https://barangay.example");
check("settings never accept the QR signing key from form data", !array_key_exists("verification_hmac_key", $cleanUrlSettings));
[$cleanHttpUrl, $settingsErrors] = settings_validate_input(array_merge($settingsInput, ["app_base_url" => "http://barangay.example"]));
check("settings reject non-HTTPS verification URL", $settingsErrors !== []);

// Barangay Clearance scope configuration.
check("clearance scope uses the clearance document type", clearance_document_type() === "clearance");
check("clearance title is Barangay Clearance", clearance_title() === "Barangay Clearance" && clearance_certificate_title() === "BARANGAY CLEARANCE");
check("clearance minimum age is 18", clearance_min_age() === 18);
check("clearance purposes include Other and standard options", clearance_purposes() === ["Employment", "Government transaction", "ID application", "Travel", "Other"]);
$requestPage = (string) file_get_contents(__DIR__ . "/../index.html");
preg_match_all('/<input type="radio" id="purpose-[^"]+" name="purpose" value="([^"]+)"/', $requestPage, $purposeRadioMatches);
check("public purpose chips preserve configured form values", ($purposeRadioMatches[1] ?? []) === clearance_purposes());
check("public purpose choices no longer use a dropdown", !str_contains($requestPage, '<select id="purpose"'));
check("purpose required marker stays attached to the label end", str_contains(
    $requestPage,
    '<legend>Purpose of Clearance / Layunin ng <span class="purpose-label-required">Clearance *</span></legend>'
) && str_contains($requestPage, ".purpose-label-required { white-space: nowrap; }"));

$rejectionTemplates = clearance_rejection_templates();
check("rejection templates include bilingual presets", count($rejectionTemplates) === 3 && array_reduce(
    $rejectionTemplates,
    fn($valid, $template) => $valid && str_contains($template["label"], " / ") && str_contains($template["message"], " / "),
    true
));
check("rejection template messages fit existing remarks field", array_reduce(
    $rejectionTemplates,
    fn($valid, $template) => $valid && mb_strlen($template["message"]) <= 255,
    true
));
check("unknown rejection template has no message", clearance_rejection_message("not_a_template") === null);

// Signed certificate verification helpers.
$signingKey = str_repeat("a", 64);
$verificationCode = verification_nonce_code();
$verificationSig = verification_signature($verificationCode, $signingKey);
check("verification codes are 64 lowercase hex characters", verification_code_is_valid($verificationCode));
check("signed QR signature is 64 lowercase hex characters", (bool) preg_match('/^[a-f0-9]{64}$/', $verificationSig));
check("signed QR rejects altered code, signature, and key", !verification_signature_ok($verificationCode, str_repeat("0", 64), $signingKey)
    && !verification_signature_ok(str_repeat("0", 64), $verificationSig, $signingKey)
    && !verification_signature_ok($verificationCode, $verificationSig, str_repeat("b", 64)));
check("masked verifier name hides first name", verification_mask_name("Juan", "Dela Cruz") === "J. Dela Cruz");
$verifyUrl = verification_signed_public_url("https://barangay.example/", $verificationCode, [
    "verification_hmac_key" => $signingKey,
]);
check("certificate QR URL carries code and signature", str_contains(
    $verifyUrl,
    "?code=" . $verificationCode . "&sig=" . $verificationSig
));
$fingerprintInput = [
    "request_number" => "CLR-20261229-ABC234",
    "document_type" => "clearance",
    "first_name" => "Juan",
    "last_name" => "Dela Cruz",
    "address" => "Sample Purok",
    "purpose" => "Employment",
    "details" => "",
    "processed_at" => "2026-12-29 12:00:00",
];
$fingerprint = verification_fingerprint($fingerprintInput, "Sample Captain", $verificationCode, $signingKey);
$fingerprintChanged = verification_fingerprint(
    array_merge($fingerprintInput, ["purpose" => "Travel"]),
    "Sample Captain",
    $verificationCode,
    $signingKey
);
check("fingerprint is stable and changes when certificate data changes", $fingerprint === verification_fingerprint(
    $fingerprintInput,
    "Sample Captain",
    $verificationCode,
    $signingKey
) && $fingerprint !== $fingerprintChanged);
check("revocation state detects revoked rows and leaves active rows printable", verification_is_revoked([
    "verification_revoked_at" => "2026-12-30 09:00:00",
]) && !verification_is_revoked(["verification_revoked_at" => null]));

$schemaText = (string) file_get_contents(__DIR__ . "/../schema.sql");
check("schema includes clearance verification and revocation fields", str_contains($schemaText, "verification_code CHAR(64)")
    && str_contains($schemaText, "captain_signatory VARCHAR(120)")
    && str_contains($schemaText, "cert_document_hash CHAR(64)")
    && str_contains($schemaText, "verification_revoked_at DATETIME")
    && str_contains($schemaText, "verification_revoked_reason VARCHAR(255)")
    && str_contains($schemaText, "UNIQUE KEY uq_requests_verification"));
$verificationText = (string) file_get_contents(__DIR__ . "/../config/verification.php");
check("verification checks columns before querying them", str_contains($verificationText, "function verification_columns_ready")
    && str_contains($verificationText, 'db_has_column($pdo, "requests", $column)'));
$verifyText = (string) file_get_contents(__DIR__ . "/../verify.php");
check("public verifier masks names and validates signed clearance lookup", str_contains($verifyText, "verification_mask_name")
    && str_contains($verifyText, "document_type = ?")
    && str_contains($verifyText, "verification_signature_ok"));
check("public verifier never renders sensitive fields or revocation reason", !str_contains($verifyText, '$result["address"]')
    && !str_contains($verifyText, '$result["birthdate"]')
    && !str_contains($verifyText, '$result["verification_revoked_reason"]'));
$dashboardText = (string) file_get_contents(__DIR__ . "/../staff/dashboard.php");
$certificateText = (string) file_get_contents(__DIR__ . "/../staff/certificate.php");
check("QR revocation is admin-only and CSRF-protected", str_contains($dashboardText, '$role !== "admin"')
    && str_contains($dashboardText, 'if ($action === "revoke_qr")')
    && str_contains($dashboardText, "check_token();"));
check("revoked clearance cannot print and dashboard shows revoked state", str_contains($certificateText, "This clearance was revoked and cannot be printed.")
    && str_contains($certificateText, 'verification_is_revoked($r)')
    && str_contains($dashboardText, "Revoked / Binawi")
    && str_contains($dashboardText, 'verification_is_revoked($r)'));
$settingsPageText = (string) file_get_contents(__DIR__ . "/../staff/settings.php");
check("settings page never displays or accepts the QR signing key", str_contains($settingsPageText, 'name="app_base_url"')
    && !str_contains($settingsPageText, 'name="verification_hmac_key"')
    && !str_contains($settingsPageText, '$settings["verification_hmac_key"]'));

// Capstone demo notice must appear on every public-facing page (and staff pages).
$publicPages = [
    "index.html" => (string) file_get_contents(__DIR__ . "/../index.html"),
    "track.php" => (string) file_get_contents(__DIR__ . "/../track.php"),
    "verify.php" => $verifyText,
    "staff/auth.php" => (string) file_get_contents(__DIR__ . "/../staff/auth.php"),
];
$noticeEn = "Student capstone project.";
$noticeFil = "Proyekto ng estudyante.";
foreach ($publicPages as $pageName => $pageText) {
    check("capstone demo notice present on " . $pageName, str_contains($pageText, $noticeEn) && str_contains($pageText, $noticeFil));
}
check("request page does not claim official government branding", !str_contains($publicPages["index.html"], "Republic of the Philippines"));
check("verify page does not claim official government verification", !str_contains($publicPages["verify.php"], "Official Certificate Verification"));

// CSV formula-injection protection.
check("csv keeps normal text", csv_safe_cell("Juan Dela Cruz") === "Juan Dela Cruz");
check("csv neutralizes equals formulas", csv_safe_cell("=1+1") === "'=1+1");
check("csv neutralizes plus/minus/at formulas", csv_safe_cell("+cmd") === "'+cmd" && csv_safe_cell("-2+3") === "'-2+3" && csv_safe_cell("@SUM(A1)") === "'@SUM(A1)");
check("csv neutralizes formulas after whitespace", csv_safe_cell("  =cmd") === "'  =cmd");
check("csv keeps empty cells empty", csv_safe_cell("") === "");

if ($failures) {
    fwrite(STDERR, count($failures) . " check(s) failed.\n");
    exit(1);
}
echo "All unit checks passed.\n";
