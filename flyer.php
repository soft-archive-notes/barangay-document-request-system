<?php
date_default_timezone_set("Asia/Manila");
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/settings.php";
require_once __DIR__ . "/config/verification.php";

$settings = get_settings($pdo);
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay Sample";
$city = trim((string) ($settings["city"] ?? "")) ?: "Sample City";
$baseUrl = verification_base_url($settings);
$portalUrl = rtrim($baseUrl, "/") . "/index.html";
$trackUrl = rtrim($baseUrl, "/") . "/track.php";
?>
<!DOCTYPE html>
<html lang="fil">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Paano Mag-request / How to Request — <?= htmlspecialchars($barangayName, ENT_QUOTES, "UTF-8") ?></title>
<style>
  @page { size: A4; margin: 10mm; }
  * { box-sizing: border-box; }
  body { margin: 0; background: #eef1f5; color: #111; font-family: Arial, Helvetica, sans-serif; line-height: 1.35; }
  .sheet { width: 210mm; min-height: 297mm; margin: 0 auto; padding: 12mm; background: #fff; }
  .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; border-bottom: 4px double #13294b; padding-bottom: 8px; margin-bottom: 12px; }
  .top h1 { margin: 0; font-size: 26px; color: #13294b; line-height: 1.15; }
  .top h2 { margin: 3px 0 0; font-size: 16px; font-weight: 600; color: #333; }
  .top .place { text-align: right; font-size: 13px; color: #333; }
  .hero { display: flex; align-items: center; gap: 16px; padding: 10px 12px; border: 2px solid #13294b; border-radius: 12px; margin-bottom: 12px; }
  .hero .qr { flex: none; width: 145px; height: 145px; display: flex; align-items: center; justify-content: center; }
  .hero .qr canvas, .hero .qr img { width: 140px; height: 140px; }
  .hero .qr-text h3 { margin: 0 0 4px; font-size: 18px; color: #13294b; }
  .hero .qr-text p { margin: 0 0 6px; font-size: 14px; }
  .hero .qr-text .url { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; font-weight: 700; overflow-wrap: anywhere; color: #13294b; }
  .steps { display: grid; gap: 10px; margin-bottom: 12px; }
  .step { display: flex; gap: 12px; align-items: flex-start; padding: 10px 12px; border-radius: 10px; background: #f3f6fb; border: 1px solid #d7e2f5; }
  .num { flex: none; width: 38px; height: 38px; border-radius: 50%; background: #13294b; color: #fff; font-weight: 800; font-size: 20px; display: flex; align-items: center; justify-content: center; }
  .step h4 { margin: 0 0 2px; font-size: 16px; }
  .step p { margin: 0; font-size: 13.5px; color: #222; }
  .help { padding: 10px 12px; border-radius: 10px; background: #fff6e0; border: 1px solid #f2d18b; color: #6b4200; font-size: 13.5px; margin-bottom: 10px; }
  .help strong { color: #8a5300; }
  .footer { font-size: 11px; color: #444; border-top: 1px solid #bbb; padding-top: 8px; display: flex; justify-content: space-between; gap: 12px; }
  .print-btn { position: fixed; right: 16px; bottom: 16px; padding: 14px 20px; border: 0; border-radius: 10px; background: #13294b; color: #fff; font-size: 16px; font-weight: 700; cursor: pointer; box-shadow: 0 4px 14px rgba(0,0,0,.2); }
  @media print {
    body { background: #fff; }
    .sheet { width: auto; min-height: 0; margin: 0; padding: 0; }
    .print-btn { display: none !important; }
  }
</style>
</head>
<body>
<div class="sheet">
  <div class="top">
    <div>
      <h1>Paano Mag-request ng Dokumento sa Barangay</h1>
      <h2>How to Request a Barangay Document</h2>
    </div>
    <div class="place">
      <strong><?= htmlspecialchars($barangayName, ENT_QUOTES, "UTF-8") ?></strong><br>
      <?= htmlspecialchars($city, ENT_QUOTES, "UTF-8") ?>
    </div>
  </div>

  <div class="hero">
    <div class="qr" id="flyer-qr" data-url="<?= htmlspecialchars($portalUrl, ENT_QUOTES, "UTF-8") ?>"></div>
    <div class="qr-text">
      <h3>I-scan ang QR code para magsimula</h3>
      <p>Scan the QR code to open the request form.</p>
      <p class="url"><?= htmlspecialchars($portalUrl, ENT_QUOTES, "UTF-8") ?></p>
    </div>
  </div>

  <div class="steps">
    <div class="step">
      <div class="num">1</div>
      <div>
        <h4>Buksan ang website / Open the website</h4>
        <p>I-scan ang QR code sa itaas o buksan ang link gamit ang telepono o computer. / Scan the QR code above or open the link on a phone or computer.</p>
      </div>
    </div>
    <div class="step">
      <div class="num">2</div>
      <div>
        <h4>Punan ang form / Fill out the form</h4>
        <p>Pumili ng dokumento, ilagay ang iyong detalye, at isumite. May gabay sa bawat hakbang. / Choose a document, enter your details, and submit. Each step has a guide.</p>
      </div>
    </div>
    <div class="step">
      <div class="num">3</div>
      <div>
        <h4>Kunin ang reference number / Get your reference number</h4>
        <p>Kunan ng screenshot, isulat, o i-print ang claim stub. Ito ang gagamitin sa pagsubaybay at pagkuha. / Take a screenshot, write it down, or print the claim stub. You will use it to track and claim.</p>
      </div>
    </div>
    <div class="step">
      <div class="num">4</div>
      <div>
        <h4>Hintayin at kunin / Wait and claim</h4>
        <p>Tingnan ang estado sa <strong><?= htmlspecialchars($trackUrl, ENT_QUOTES, "UTF-8") ?></strong>. Magdala ng valid ID at claim stub o reference number kapag kukunin ang dokumento. / Check your status at the Track Request page. Bring a valid ID and your claim stub or reference number when claiming.</p>
      </div>
    </div>
  </div>

  <div class="help">
    <strong>Walang smartphone o internet? / No smartphone or internet?</strong><br>
    Humingi ng tulong sa staff ng barangay. Maaari ka nilang tulungan sa papel na kahilingan at naka-print na claim stub. / Ask barangay staff for help. They can assist with a paper request and a printed claim stub.
  </div>

  <div class="footer">
    <span>Student capstone project. Not an official government website. Demo only: use sample data. Do not enter real personal information.</span>
    <span>Barangay Service Portal</span>
  </div>
</div>
<button type="button" class="print-btn" onclick="window.print()">Print flyer</button>
<script src="assets/vendor/qrcode.min.js?v=20261225"></script>
<script>
(function () {
  var box = document.getElementById("flyer-qr");
  if (!box || typeof window.QRCode !== "function") { return; }
  new window.QRCode(box, {
    text: box.getAttribute("data-url") || "",
    width: 140,
    height: 140
  });
})();
</script>
</body>
</html>
