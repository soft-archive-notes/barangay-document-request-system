<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/document.php";
require_once __DIR__ . "/../config/verification.php";

if (function_exists("enforce_session_timeout")) {
    enforce_session_timeout($pdo);
}

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

date_default_timezone_set("Asia/Manila");

$stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'approved' AND document_type = ?");
$stmt->execute([(int) ($_GET["id"] ?? 0), clearance_document_type()]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    exit("Only approved requests can be printed. / Mga aprubadong kahilingan lamang ang maaaring i-print.");
}

if (verification_columns_ready($pdo) && verification_is_revoked($r)) {
    http_response_code(410);
    exit("This clearance was revoked and cannot be printed. / Binawi ang clearance na ito at hindi na maaaring i-print.");
}

log_action($pdo, "opened certificate", $r["request_number"]);

$verifiedRequest = verification_ensure_for_request($pdo, (int) $r["id"]);
if ($verifiedRequest !== null) {
    $r = $verifiedRequest;
}

$settings = get_settings($pdo);
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay Estefania";
$city = trim((string) ($settings["city"] ?? "")) ?: "Bacolod City";
$addressLine = trim((string) ($settings["address_line"] ?? "")) ?: ($barangayName . ", " . $city . " 6100, Philippines");
$contactNumbers = trim((string) ($settings["contact_numbers"] ?? ""));
$motto = trim((string) ($settings["motto"] ?? ""));
$watermarkEnabled = ($settings["watermark_enabled"] ?? "1") === "1";
$captain   = trim((string) ($settings["captain_name"] ?? "")) ?: "HON. SAMPLE PUNONG BARANGAY";
$members   = setting_lines((string) ($settings["council_members"] ?? ""));
$sk        = trim((string) ($settings["sk_chair_name"] ?? ""));
$secretary = trim((string) ($settings["secretary_name"] ?? ""));
$treasurer = trim((string) ($settings["treasurer_name"] ?? ""));

$title = clearance_certificate_title();
$verificationCode = trim((string) ($r["verification_code"] ?? ""));
$documentFingerprint = trim((string) ($r["cert_document_hash"] ?? ""));
$signingKey = verification_hmac_key($settings);
$verifyUrl = "";
if (verification_columns_ready($pdo)
    && verification_code_is_valid($verificationCode)
    && preg_match('/^[a-f0-9]{64}$/', $documentFingerprint)
    && !verification_is_revoked($r)
    && $signingKey !== "") {
    $verifyUrl = verification_signed_public_url(
        verification_base_url($settings),
        $verificationCode,
        $settings
    );
}
$fingerprintShort = $verifyUrl !== "" ? verification_fingerprint_short($documentFingerprint) : "";

$name = mb_strtoupper(implode(" ", array_filter(
    [$r["first_name"], preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', trim((string) $r["middle_name"])) ? "" : $r["middle_name"], $r["last_name"]]
)), "UTF-8");
$address = $r["address"];
$details = trim((string) ($r["details"] ?? ""));
$purpose = ($r["purpose"] === "Other" && $details !== "") ? $details : $r["purpose"];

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
    $ageText = "$age years old, born on " . $bd->format("F j, Y");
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
$paras[] = "$who is a bona fide resident of $where.";
$paras[] = "This is to further certify that the above-named person has no derogatory record on file in this Barangay as of the date of this issuance.";
$paras[] = "This clearance is being issued upon the request of the above-named person for $forP and for whatever legal purpose this may serve $him best.";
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
  .captain { margin: .45in 0 0 auto; width: 3.1in; text-align: center; line-height: 1.3; }
  .verify-block { display:flex; align-items:center; gap:10px; max-width:4.7in; margin:14px 0 0 auto; padding-top:8px; border-top:1px solid #000; font:10px/1.3 Arial,sans-serif; }
  .verify-qr { flex:none; width:1.35in; height:1.35in; padding:.06in; border:1px solid #000; background:#fff; }
  .verify-qr canvas,.verify-qr img { display:block; width:100% !important; height:100% !important; }
  .verify-copy { min-width:0; overflow-wrap:anywhere; }
  .verify-fingerprint { font-family:ui-monospace,monospace; font-weight:bold; }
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

      <div class="captain">
        <b><u><?= h($captain) ?></u></b><br>Punong Barangay
      </div>
      <?php if ($verifyUrl !== ""): ?>
      <div class="verify-block">
        <div class="verify-qr" id="verify-qr" data-url="<?= h($verifyUrl) ?>" role="img" aria-label="Signed QR code to verify this clearance / Nilagdaang QR code para beripikahin ang clearance"></div>
        <div class="verify-copy">
          <strong>VERIFY CLEARANCE / BERIPIKAHIN ANG CLEARANCE</strong><br>
          Scan to check the status of this Barangay Clearance. / I-scan upang tingnan ang katayuan ng Barangay Clearance na ito.<br>
          Fingerprint / Fingerprint: <span class="verify-fingerprint"><?= h($fingerprintShort) ?></span>
        </div>
      </div>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php if ($verifyUrl !== ""): ?>
<script src="../assets/vendor/qrcode.min.js"></script>
<script>
(() => {
  const box = document.getElementById("verify-qr");
  if (!box || typeof window.QRCode !== "function") return;
  new window.QRCode(box, {
    text: box.getAttribute("data-url") || "",
    width: 320,
    height: 320,
    correctLevel: window.QRCode.CorrectLevel.L
  });
})();
</script>
<?php endif; ?>
</body>
</html>
