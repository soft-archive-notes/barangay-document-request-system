<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";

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
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay Estefania";
$city = trim((string) ($settings["city"] ?? "")) ?: "Bacolod City";
$addressLine = trim((string) ($settings["address_line"] ?? "")) ?: ($barangayName . ", " . $city . " 6100, Philippines");
$contactNumbers = trim((string) ($settings["contact_numbers"] ?? ""));
$motto = trim((string) ($settings["motto"] ?? ""));
$watermarkEnabled = ($settings["watermark_enabled"] ?? "1") === "1";
$captain   = trim((string) ($r["captain_signatory"] ?? "")) ?: (trim((string) ($settings["captain_name"] ?? "")) ?: "HON. SAMPLE PUNONG BARANGAY");
$signatureUrl = verification_signature_url_from_name((string) ($r["captain_signature_file"] ?? ""));
$verificationCode = trim((string) ($r["verification_code"] ?? ""));
$documentHash = trim((string) ($r["cert_document_hash"] ?? ""));
$hasVerification = verification_code_is_valid($verificationCode)
    && (bool) preg_match('/^[a-f0-9]{64}$/', $documentHash);
$verifyUrl = $hasVerification ? verification_public_url(verification_base_url($settings), $verificationCode) : "";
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
$where = blank($address) . (stripos($address, $barangayName) === false ? ", " . h($barangayName) : "") . ", " . h($city);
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
  .text { text-indent: .5in; text-align: justify; }
  .blank { display: inline-block; text-indent: 0; min-width: 1in; padding: 0 8px; border-bottom: 1px solid #000; text-align: center; font-weight: bold; }
  .sign { width: 3.2in; border-top: 1px solid #000; margin-top: .55in; line-height: 1.3; }
  .captain { margin: .45in 0 0 auto; width: 3.1in; text-align: center; line-height: 1.3; }
  .captain-sign { display: block; max-height: .6in; max-width: 2.2in; margin: 0 auto 2px; object-fit: contain; }
  .verify-block { display: flex; align-items: center; gap: 9px; width: 100%; max-width: 5in; margin: .22in 0 0 auto; padding-top: 7px; border-top: 1px solid #000; line-height: 1.28; }
  .verify-qr { flex: none; width: .95in; height: .95in; padding: 3px; border: 1px solid #000; background: #fff; }
  .verify-qr img, .verify-qr canvas { display: block; width: 100% !important; height: 100% !important; }
  .verify-text { min-width: 0; font-size: 9px; text-align: left; overflow-wrap: anywhere; }
  .verify-text strong { font-size: 10px; letter-spacing: 0.03em; }
  .verify-fp { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 10px; font-weight: bold; letter-spacing: 0.05em; }
  .verify-url { display: block; margin-top: 2px; font-size: 6.8px; line-height: 1.2; color: #333; word-break: break-all; }
  .sample { position: absolute; top: 45%; left: 0; width: 100%; text-align: center; transform: rotate(-35deg);
            font: bold 64px Arial, sans-serif; color: rgba(200,0,0,.18); pointer-events: none; }
  .print { display: block; width: 8.5in; margin: 0 auto; padding: 22px; font-size: 28px; }
  @media print { body { background: #fff; } .print { display: none; } }
</style>
</head>
<body>
<button class="print" onclick="window.print()">Print</button>
<div class="page">
  <?php if ($watermarkEnabled): ?>
  <!-- Keep this mark while the system is only a school demo -->
  <div class="sample">SAMPLE - NOT VALID</div>
  <?php endif; ?>

  <header>
    <div><?= logo("seal.png", "Barangay seal") ?><?php if ($motto !== ""): ?><div class="motto"><?= h($motto) ?></div><?php endif; ?></div>
    <div>
      <div>Republic of the Philippines</div>
      <h2>TANGGAPAN NG SANGGUNIANG BARANGAY</h2>
      <b><?= h($addressLine) ?></b><?php if ($contactNumbers !== ""): ?><br><?= h($contactNumbers) ?><?php endif; ?>
    </div>
    <?= logo("bagong.png", "Bagong Pilipinas") ?>
  </header>

  <div class="body">
    <aside>
      <p><u>Punong Barangay</u></p>
      <p><b><?= h($captain) ?></b></p>
      <?php if ($members): ?>
      <p><u>Members, Sangguniang Barangay</u></p>
      <?php foreach ($members as $m): ?><p><b>HON. <?= h($m) ?></b></p><?php endforeach; ?>
      <?php endif; ?>
      <?php if ($sk !== ""): ?><p><b><?= h($sk) ?></b><br>SK Chairman</p><?php endif; ?>
      <?php if ($secretary !== ""): ?><p><b><?= h($secretary) ?></b><br>Barangay Secretary</p><?php endif; ?>
      <?php if ($treasurer !== ""): ?><p><b><?= h($treasurer) ?></b><br>Barangay Treasurer</p><?php endif; ?>
    </aside>

    <section>
      <h1<?= strlen($title) > 26 ? ' class="long"' : '' ?>><?= h($title) ?></h1>
      <div class="ref-line">Reference No.: <strong><?= h($r["request_number"] ?? "") ?></strong></div>
      <div class="for">*For &nbsp; <?= h($purpose) ?></div>
      <p><b><i>TO WHOM IT MAY CONCERN:</i></b></p>
      <?php foreach ($paras as $p): ?>
      <p class="text"><?= $p ?></p>
      <?php endforeach; ?>

      <?php if ($attest): ?>
      <p>I am attesting to the fact that I have<br>personally confirmed the indigency<br>status of the above named resident<br>
        of <?= blank($address) ?><br>this Barangay.</p>
      <div class="sign">Purok President / HOA President / Monitoring<br><small>Name &amp; Signature</small></div>
      <p>Date: ______________________</p>
      <?php endif; ?>

      <?php if ($jobseekerSign): ?>
      <p>Signed in the presence of:</p>
      <div class="sign">Signature over printed name of First-Time Jobseeker</div>
      <?php endif; ?>

      <div class="captain">
        <?php if ($signatureUrl !== ""): ?><img class="captain-sign" src="<?= h($signatureUrl) ?>" alt="Punong Barangay signature"><?php endif; ?>
        <b><u><?= h($captain) ?></u></b><br>Punong Barangay
      </div>

      <?php if ($hasVerification): ?>
      <div class="verify-block">
        <div class="verify-qr" id="verify-qr" data-url="<?= h($verifyUrl) ?>" aria-label="QR code to verify this certificate"></div>
        <div class="verify-text">
          <strong>DIGITALLY VERIFIED E-COPY</strong><br>
          Scan the QR code to verify this certificate against the official barangay record. The short fingerprint below must match the verification page.<br>
          Fingerprint: <span class="verify-fp"><?= h($fingerprintShort) ?></span>
          <span class="verify-url"><?= h($verifyUrl) ?></span>
        </div>
      </div>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php if ($hasVerification): ?>
<script src="../assets/vendor/qrcode.min.js"></script>
<script>
(function () {
  var box = document.getElementById("verify-qr");
  if (!box || typeof window.QRCode !== "function") { return; }
  new window.QRCode(box, {
    text: box.getAttribute("data-url") || "",
    width: 104,
    height: 104
  });
})();
</script>
<?php endif; ?>
</body>
</html>
