<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/certificate_render.php";

if (function_exists("enforce_session_timeout")) {
    enforce_session_timeout($pdo);
}

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

date_default_timezone_set("Asia/Manila");

$stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'approved'");
$stmt->execute([(int) ($_GET["id"] ?? 0)]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    exit("Only approved requests can be printed.");
}

log_action($pdo, "opened certificate", $r["request_number"]);

// Lazily issue verification fields for approved legacy rows too. If the
// schema has not been migrated yet, the certificate still renders without QR.
$verifiedRow = verification_ensure_for_request($pdo, (int) $r["id"]);
if ($verifiedRow !== null) {
    $r = $verifiedRow;
}

$settings = get_settings($pdo);
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay Sample";
$city = trim((string) ($settings["city"] ?? "")) ?: "Sample City";
$addressLine = trim((string) ($settings["address_line"] ?? "")) ?: ($barangayName . ", " . $city . " 0000, Philippines");
$contactNumbers = trim((string) ($settings["contact_numbers"] ?? ""));
$motto = trim((string) ($settings["motto"] ?? ""));
$watermarkEnabled = ($settings["watermark_enabled"] ?? "1") === "1";
$captain   = trim((string) ($r["captain_signatory"] ?? "")) ?: (trim((string) ($settings["captain_name"] ?? "")) ?: "Sample Punong Barangay");
$signatureUrl = verification_signature_url_from_name((string) ($r["captain_signature_file"] ?? ""));
$verificationCode = trim((string) ($r["verification_code"] ?? ""));
$documentHash = trim((string) ($r["cert_document_hash"] ?? ""));
$hasVerification = verification_code_is_valid($verificationCode)
    && (bool) preg_match('/^[a-f0-9]{64}$/', $documentHash);
$verifyUrl = $hasVerification ? verification_signed_public_url(verification_base_url($settings), $verificationCode, $settings) : "";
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

// Wording that depends on sex. Old requests with no sex saved keep "male/female" and "him/her"
$sex = $r["sex"] ?? "";
if ($sex === "Male")        { $sexWord = "male";   $him = "him"; }
elseif ($sex === "Female")  { $sexWord = "female"; $him = "her"; }
else                        { $sexWord = "male/female"; $him = "him/her"; }

// Age and birthdate (old requests have none, so they keep "of legal age")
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

function blank($v) { return '<span class="blank">' . h($v) . '</span>'; }

$who   = "This is to certify that " . blank($name) . ", $ageText, $sexWord, Filipino Citizen";
$whereSuffix = "";
if ($barangayName !== "" && stripos($address, $barangayName) === false) {
    $whereSuffix .= ", " . h($barangayName);
}
if ($city !== "" && stripos($address, $city) === false) {
    $whereSuffix .= ", " . h($city);
}
$where = blank($address) . $whereSuffix;
$forP  = blank($purpose);
$issuedDate = new DateTime("today");
if (!empty($r["processed_at"])) {
    try {
        $issuedDate = new DateTime((string) $r["processed_at"]);
    } catch (Throwable $e) {
        $issuedDate = new DateTime("today");
    }
}
$issued = 'Issued this ' . blank($issuedDate->format("jS")) . ' day of ' . blank($issuedDate->format("F")) . ', ' . $issuedDate->format("Y")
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
        $paras[] = "$who is the owner/operator of " . blank($details) . ", located at $where.";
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

// Shows a logo if the image file is in this folder, or an empty circle if not
function logo($file, $label) {
    if (file_exists(__DIR__ . "/" . $file)) {
        return '<img class="logo" src="' . $file . '" alt="' . $label . '">';
    }
    return '<div class="logo empty">' . $label . '</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=850">
<title>Certificate <?= h($r["request_number"]) ?></title>
<style>
  @page { size: 8.5in 13in; margin: 0; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #888; color: #000; font-family: "Times New Roman", serif;
         -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .page { position: relative; overflow: hidden; width: 8.5in; height: 12.9in; margin: 0 auto; padding: .45in; background: #fff; }
  header { display: flex; align-items: center; justify-content: space-between; text-align: center;
           border-bottom: 5px double #5f8a3c; padding-bottom: 10px; }
  header h2 { margin: 2px 0; font-size: 18px; }
  .logo { width: 1.15in; height: 1.15in; object-fit: contain; }
  .empty { border: 1px dashed #999; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 11px; color: #777; }
  .motto { font: bold 22px Arial, sans-serif; }
  .body { display: flex; }
  aside { width: 2.05in; flex: none; border-right: 5px double #5f8a3c; padding: 8px 8px 0 0; font-size: 12px; min-height: 9.6in; }
  aside p { margin: 0 0 9px; }
  section { flex: 1; padding: 12px 0 0 .22in; font-size: 16px; line-height: 1.6; }
  h1 { text-align: center; font-size: 27px; margin: 0 0 6px; }
  h1.long { font-size: 21px; }
  .for { border: 1px solid #000; border-radius: 8px; padding: 4px 10px; text-align: center; font-weight: bold; text-transform: uppercase; }
  .ref-line { text-align: center; font-size: 11px; margin: -3px 0 8px; letter-spacing: 0.02em; }
  .body section p { margin: 0 0 8px; }
  .text { text-indent: .5in; text-align: justify; }
  .blank { display: inline-block; text-indent: 0; min-width: 1in; padding: 0 8px; border-bottom: 1px solid #000; text-align: center; font-weight: bold; }
  .sign { width: 3.2in; border-top: 1px solid #000; margin-top: .42in; line-height: 1.3; }
  .captain { margin: .35in 0 0 auto; width: 3.1in; text-align: center; line-height: 1.3; }
  .captain-sign { display: block; max-height: .6in; max-width: 2.2in; margin: 0 auto 2px; object-fit: contain; }
  .verify-block { display: flex; align-items: center; gap: .12in; width: 100%; max-width: 5.2in; margin: .16in 0 0 auto; padding-top: 8px; border-top: 1px solid #000; line-height: 1.28; }
  /* Large QR + 4-module white quiet zone so a phone camera can scan the
     printed page reliably even with the full signed verification URL. */
  .verify-qr { flex: none; width: 1.55in; height: 1.55in; padding: .10in; border: 1px solid #000; background: #fff; }
  .verify-qr img, .verify-qr canvas { display: block; width: 100% !important; height: 100% !important; }
  .verify-text { min-width: 0; font-size: 9.5px; text-align: left; overflow-wrap: anywhere; }
  .verify-text strong { font-size: 10.5px; letter-spacing: 0.03em; }
  .verify-site { font-weight: bold; font-size: 9.5px; overflow-wrap: anywhere; }
  .verify-fp { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 10.5px; font-weight: bold; letter-spacing: 0.05em; }
  .verify-url { display: block; margin-top: 3px; font-size: 7.2px; line-height: 1.2; color: #333; word-break: break-all; }
  .sample { position: absolute; top: 45%; left: 0; width: 100%; text-align: center; transform: rotate(-35deg);
            font: bold 64px Arial, sans-serif; color: rgba(200,0,0,.18); pointer-events: none; }
  .print { display: block; width: 8.5in; margin: 0 auto; padding: 22px; font-size: 28px; }
  @media print { body { background: #fff; } .print { display: none; } }
</style>
</head>
<body>
<button class="print" onclick="window.print()">Print</button>
<div class="page">
  <div class="sheet">
    <?= render_certificate_body($r, $settings, __DIR__) ?>
  </div>
</div>
<?php if ($hasVerification): ?>
<script src="../assets/vendor/qrcode.min.js?v=3"></script>
<script>
(function () {
  var box = document.getElementById("verify-qr");
  if (!box || typeof window.QRCode !== "function") { return; }
  new window.QRCode(box, {
    text: box.getAttribute("data-url") || "",
    width: 600,
    height: 600,
    correctLevel: QRCode.CorrectLevel.L
  });
})();
</script>
<?php endif; ?>
<script>
(function () {
  var page = document.querySelector(".page");
  var sheet = document.querySelector(".sheet");
  if (!page || !sheet) { return; }
  // Long templates (e.g. Indigency with attestation + QR) can exceed one
  // 8.5x13in sheet. Scale the content slightly so the QR/footer is never
  // clipped at the bottom of the printed page.
  function fitCertificate() {
    sheet.style.transform = "";
    var cs = window.getComputedStyle(page);
    var available = page.clientHeight
      - (parseFloat(cs.paddingTop) || 0)
      - (parseFloat(cs.paddingBottom) || 0);
    var used = sheet.offsetHeight;
    if (used > available + 0.5 && available > 0) {
      var scale = Math.max(0.72, (available / used) * 0.992);
      sheet.style.transformOrigin = "top center";
      sheet.style.transform = "scale(" + scale.toFixed(4) + ")";
    }
  }
  fitCertificate();
  window.addEventListener("load", fitCertificate);
  window.addEventListener("beforeprint", fitCertificate);
})();
</script>
</body>
</html>
