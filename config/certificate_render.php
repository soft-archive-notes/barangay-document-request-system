<?php
// Shared certificate body renderer.
// Used by staff/certificate.php (print) and staff/edit-certificate.php (preview).
// Returns the certificate body HTML string for a request row + settings.
// The caller wraps it in the full page shell.

require_once __DIR__ . "/settings.php";
require_once __DIR__ . "/verification.php";

function certificate_logo(string $file, string $label, string $staffDir): string {
    $path = $staffDir . "/" . $file;
    if (file_exists($path) && @filesize($path) > 0) {
        // Cache-bust after an admin upload/replacement. Hosts cache images for
        // weeks; without this, a browser that saw an older broken/0-byte file
        // keeps showing a broken image even after the file is fixed.
        $version = @filemtime($path) ?: 0;
        $hash = @md5_file($path);
        if ($hash) {
            $version = $version . "-" . substr($hash, 0, 8);
        }
        $src = $file . "?v=" . rawurlencode((string) $version);
        return '<img class="logo" src="' . h($src) . '" alt="' . h($label) . '">';
    }
    return '<div class="logo empty">' . h($label) . '</div>';
}

function render_certificate_body(array $r, array $settings, string $staffDir): string {
    $barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay Sample";
    $city = trim((string) ($settings["city"] ?? "")) ?: "Sample City";
    $addressLine = trim((string) ($settings["address_line"] ?? "")) ?: ($barangayName . ", " . $city . " 0000, Philippines");
    $contactNumbers = trim((string) ($settings["contact_numbers"] ?? ""));
    $motto = trim((string) ($settings["motto"] ?? ""));
    $watermarkEnabled = ($settings["watermark_enabled"] ?? "1") === "1";
    $captain = trim((string) ($r["captain_signatory"] ?? "")) ?: (trim((string) ($settings["captain_name"] ?? "")) ?: "Sample Punong Barangay");
    $verificationCode = trim((string) ($r["verification_code"] ?? ""));
    $documentHash = trim((string) ($r["cert_document_hash"] ?? ""));
    $hasVerification = (bool) preg_match('/^[a-f0-9]{64}$/', $verificationCode)
        && (bool) preg_match('/^[a-f0-9]{64}$/', $documentHash);
    $verifyUrl = $hasVerification ? verification_signed_public_url(verification_base_url($settings), $verificationCode, $settings) : "";
    $verifyHost = $hasVerification ? (string) (parse_url($verifyUrl, PHP_URL_HOST) ?? "") : "";
    $fingerprintShort = $hasVerification ? verification_fingerprint_short($documentHash) : "";

    $members   = setting_lines((string) ($settings["council_members"] ?? ""));
    $sk        = trim((string) ($settings["sk_chair_name"] ?? ""));
    $secretary = trim((string) ($settings["secretary_name"] ?? ""));
    $treasurer = trim((string) ($settings["treasurer_name"] ?? ""));

    $titles = [
        "indigency"  => "CERTIFICATE OF INDIGENCY",
        "clearance"  => "BARANGAY CLEARANCE",
        "residency"  => "CERTIFICATE OF RESIDENCY",
        "business"   => "BARANGAY BUSINESS CLEARANCE",
        "good_moral" => "CERTIFICATE OF GOOD MORAL CHARACTER",
        "jobseeker"  => "FIRST-TIME JOBSEEKER CERTIFICATION",
        "cedula"     => "CERTIFICATION FOR CEDULA",
    ];
    $type = $r["document_type"] ?? "indigency";
    if (!isset($titles[$type])) { $type = "indigency"; }
    $title = $titles[$type];

    $name = mb_strtoupper(implode(" ", array_filter(
        [$r["first_name"], preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', trim((string) $r["middle_name"])) ? "" : $r["middle_name"], $r["last_name"]]
    )), "UTF-8");
    $address = $r["address"];
    $details = trim((string) ($r["details"] ?? ""));
    $purpose = ($r["purpose"] === "Other" && $details !== "" && $type !== "business") ? $details : $r["purpose"];

    $sex = $r["sex"] ?? "";
    if ($sex === "Male")        { $sexWord = "male";   $him = "him"; }
    elseif ($sex === "Female")  { $sexWord = "female"; $him = "her"; }
    else                        { $sexWord = "male/female"; $him = "him/her"; }

    $ageText = "of legal age";
    if (!empty($r["birthdate"]) && $r["birthdate"] !== "0000-00-00") {
        $bd = new DateTime($r["birthdate"]);
        $age = $bd->diff(new DateTime("today"))->y;
        if (in_array($type, ["clearance", "good_moral", "jobseeker", "cedula"], true)) {
            $ageText = "$age years old, born on " . $bd->format("F j, Y");
        } else {
            $ageText = "of legal age ($age years old)";
        }
    }

    $who   = "This is to certify that <span class=\"blank\">" . h($name) . "</span>, $ageText, $sexWord, Filipino Citizen";
    $whereSuffix = "";
    if ($barangayName !== "" && stripos($address, $barangayName) === false) {
        $whereSuffix .= ", " . h($barangayName);
    }
    if ($city !== "" && stripos($address, $city) === false) {
        $whereSuffix .= ", " . h($city);
    }
    $where = "<span class=\"blank\">" . h($address) . "</span>" . $whereSuffix;
    $forP  = "<span class=\"blank\">" . h($purpose) . "</span>";
    $issuedDate = new DateTime("today");
    if (!empty($r["processed_at"])) {
        try {
            $issuedDate = new DateTime((string) $r["processed_at"]);
        } catch (Throwable $e) {
            $issuedDate = new DateTime("today");
        }
    }
    $issued = 'Issued this <span class="blank">' . h($issuedDate->format("jS")) . '</span> day of <span class="blank">' . h($issuedDate->format("F")) . '</span>, ' . $issuedDate->format("Y")
            . ' at ' . h($barangayName) . ', ' . h($city) . ', Philippines.';

    $paras = [];
    $attest = false;
    $jobseekerSign = false;

    switch ($type) {
        case "clearance":
            $paras[] = "$who is a bona fide resident of $where.";
            $paras[] = "This is to further certify that the above-named person has no derogatory record on file in this Barangay as of the date of this issuance.";
            $paras[] = "This clearance is being issued upon the request of the above-named person for $forP and for whatever legal purpose this may serve $him best.";
            break;
        case "residency":
            $paras[] = "$who is a bona fide resident of $where.";
            $paras[] = "This certification is being issued upon the request of the above-named person as proof of residency, for $forP and for whatever legal purpose this may serve $him best.";
            break;
        case "business":
            $paras[] = "$who is the owner/operator of <span class=\"blank\">" . h($details) . "</span>, located at $where.";
            $paras[] = "This is to further certify that the said business has no objection from this Barangay and is cleared to operate within its jurisdiction, subject to existing laws and ordinances.";
            $paras[] = "This clearance is being issued upon the request of the above-named person for $forP and for whatever legal purpose it may serve.";
            break;
        case "good_moral":
            $paras[] = "$who is a bona fide resident of $where.";
            $paras[] = "This is to further certify that the above-named person is of good moral character and has no derogatory record on file in this Barangay.";
            $paras[] = "This certification is being issued upon the request of the above-named person for $forP and for whatever legal purpose this may serve $him best.";
            break;
        case "jobseeker":
            $paras[] = "$who is a bona fide resident of $where.";
            $paras[] = "This is to certify that the above-named person is a first-time jobseeker and qualified to avail of the benefits under Republic Act No. 11261, otherwise known as the First Time Jobseekers Assistance Act of 2019.";
            $paras[] = "This certification is valid for one (1) year from the date of issuance and is being issued upon the request of the above-named person for $forP.";
            $jobseekerSign = true;
            break;
        case "cedula":
            $paras[] = "$who is a bona fide resident of $where.";
            $paras[] = "This certification is being issued upon the request of the above-named person to support the issuance of a Community Tax Certificate (Cedula), for $forP and for whatever legal purpose this may serve $him best.";
            break;
        default: // indigency
            $paras[] = "$who is a bona fide resident of $where.";
            $paras[] = "This is to further certify that the above-named person per confirmation of the undersigned Purok/HOA President is an indigent.";
            $paras[] = "This certification is being issued upon the request of the above-named person for $forP and for whatever legal purpose this may serve $him best.";
            $attest = true;
    }
    $paras[] = $issued;

    $signatureUrl = verification_signature_url_from_name((string) ($r["captain_signature_file"] ?? ""));

    $html = [];
    if ($watermarkEnabled) {
        $html[] = '  <div class="sample">SAMPLE - NOT VALID</div>';
    }
    $html[] = '';
    $html[] = '  <header>';
    $html[] = '    <div>' . certificate_logo("seal.png", "Barangay seal", $staffDir);
    if ($motto !== "") {
        $html[] = '<div class="motto">' . h($motto) . '</div>';
    }
    $html[] = '</div>';
    $html[] = '    <div>';
    $html[] = '      <h2>TANGGAPAN NG SANGGUNIANG BARANGAY</h2>';
    $html[] = '      <b>' . h($addressLine) . '</b>';
    if ($contactNumbers !== "") {
        $html[] = '<br>' . h($contactNumbers);
    }
    $html[] = '    </div>';
    $html[] = '    ' . certificate_logo("bagong.png", "Logo", $staffDir);
    $html[] = '  </header>';
    $html[] = '';
    $html[] = '  <div class="body">';
    $html[] = '    <aside>';
    $html[] = '      <p><u>Punong Barangay</u></p>';
    $html[] = '      <p><b>' . h($captain) . '</b></p>';
    if ($members) {
        $html[] = '      <p><u>Members, Sangguniang Barangay</u></p>';
        foreach ($members as $m) {
            $html[] = '      <p><b>HON. ' . h($m) . '</b></p>';
        }
    }
    if ($sk !== "") {
        $html[] = '      <p><b>' . h($sk) . '</b><br>SK Chairman</p>';
    }
    if ($secretary !== "") {
        $html[] = '      <p><b>' . h($secretary) . '</b><br>Barangay Secretary</p>';
    }
    if ($treasurer !== "") {
        $html[] = '      <p><b>' . h($treasurer) . '</b><br>Barangay Treasurer</p>';
    }
    $html[] = '    </aside>';
    $html[] = '';
    $html[] = '    <section>';
    $html[] = '      <h1' . (strlen($title) > 26 ? ' class="long"' : '') . '>' . h($title) . '</h1>';
    $html[] = '      <div class="ref-line">Reference No.: <strong>' . h($r["request_number"] ?? "") . '</strong></div>';
    $html[] = '      <div class="for">*For &nbsp; ' . h($purpose) . '</div>';
    $html[] = '      <p><b><i>TO WHOM IT MAY CONCERN:</i></b></p>';
    foreach ($paras as $p) {
        $html[] = '      <p class="text">' . $p . '</p>';
    }
    if ($attest) {
        $html[] = '      <p>I am attesting to the fact that I have<br>personally confirmed the indigency<br>status of the above named resident<br>';
        $html[] = '        of <span class="blank">' . h($address) . '</span><br>this Barangay.</p>';
        $html[] = '      <div class="sign">Purok President / HOA President / Monitoring<br><small>Name &amp; Signature</small></div>';
        $html[] = '      <p>Date: ______________________</p>';
    }
    if ($jobseekerSign) {
        $html[] = '      <p>Signed in the presence of:</p>';
        $html[] = '      <div class="sign">Signature over printed name of First-Time Jobseeker</div>';
    }
    $html[] = '      <div class="captain">';
    if ($signatureUrl !== "") {
        $html[] = '        <img class="captain-sign" src="' . h($signatureUrl) . '" alt="Punong Barangay signature">';
    }
    $html[] = '        <b><u>' . h($captain) . '</u></b><br>Punong Barangay';
    $html[] = '      </div>';
    if ($hasVerification) {
        $html[] = '      <div class="verify-block">';
        $html[] = '        <div class="verify-qr" id="verify-qr" data-url="' . h($verifyUrl) . '" aria-label="QR code to verify this certificate"></div>';
        $html[] = '        <div class="verify-text">';
        $html[] = '          <strong>DIGITALLY VERIFIED E-COPY</strong><br>';
        $html[] = '          Scan the QR code with your phone camera to open the official verification website:<br>';
        if ($verifyHost !== "") {
            $html[] = '          <span class="verify-site">' . h($verifyHost) . '</span><br>';
        }
        $html[] = '          The short fingerprint below must match the verification page.<br>';
        $html[] = '          Fingerprint: <span class="verify-fp">' . h($fingerprintShort) . '</span>';
        $html[] = '          <span class="verify-url">' . h($verifyUrl) . '</span>';
        $html[] = '        </div>';
        $html[] = '      </div>';
    }
    $html[] = '    </section>';
    $html[] = '  </div>';

    return implode("\n", $html);
}
