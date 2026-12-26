<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/processing.php";
require_once __DIR__ . "/../config/fees.php";

enforce_session_timeout($pdo);
date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

$id = (int) ($_GET["id"] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ?");
$stmt->execute([$id]);
$r = $stmt->fetch();

if (!$r) {
    http_response_code(404);
    exit("Request not found.");
}

log_action($pdo, "opened claim stub", (string) ($r["request_number"] ?? ""));

$docLabels = [
    "indigency"  => "Certificate of Indigency",
    "clearance"  => "Barangay Clearance",
    "residency"  => "Certificate of Residency",
    "business"   => "Business Clearance",
    "good_moral" => "Certificate of Good Moral Character",
    "jobseeker"  => "First-Time Jobseeker Certification",
    "cedula"     => "Cedula Certification",
];
$docLabel = $docLabels[$r["document_type"] ?? ""] ?? "Barangay Document";
$middle = preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', trim((string) ($r["middle_name"] ?? "")))
    ? "" : trim((string) ($r["middle_name"] ?? ""));
$name = implode(" ", array_filter([$r["first_name"] ?? "", $middle, $r["last_name"] ?? ""]));
$status = strtolower((string) ($r["status"] ?? "pending"));
$statusLabels = ["pending" => "Pending / Nakabinbin", "approved" => "Approved / Aprubado", "rejected" => "Not approved / Hindi aprubado"];
$statusLabel = $statusLabels[$status] ?? ucfirst($status);
$ref = (string) ($r["request_number"] ?? "");
$created = (string) ($r["created_at"] ?? "");
$office = get_office_status($pdo);
$officeStatus = strtolower((string) ($office["status"] ?? "open"));
$officeLabel = $officeStatus === "closed" ? "Closed / Sarado" : ($officeStatus === "limited" ? "Limited / Limitado" : "Open / Bukas");
$officeNote = trim((string) ($office["note"] ?? ""));
$isNew = (string) ($_GET["created"] ?? "") === "1";
$settings = get_settings($pdo);
$trackUrl = rtrim(verification_base_url($settings), "/") . "/track.php?ref=" . rawurlencode($ref);
$targetInfo = processing_target_info($settings, $created, (string) ($r["document_type"] ?? ""), $status);
$hasFeeCols = array_key_exists("fee_amount", $r);
$feeDisplay = fee_request_display($r, $settings);
$orNumber = trim((string) ($r["or_number"] ?? ""));
$releasedAt = trim((string) ($r["released_at"] ?? ""));
$releasedBy = trim((string) ($r["released_by"] ?? ""));
$guardianName = trim((string) ($r["guardian_name"] ?? ""));
$guardianRel = trim((string) ($r["guardian_relationship"] ?? ""));
$guardianContact = trim((string) ($r["guardian_contact"] ?? ""));
$guardianConsentAt = trim((string) ($r["guardian_consent_at"] ?? ""));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Claim Stub <?= h($ref) ?> — Barangay Staff</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; background: #eef1f5; color: #111; font-family: Arial, Helvetica, sans-serif; }
  .wrap { max-width: 720px; margin: 0 auto; padding: 18px; }
  .top-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; margin-bottom: 14px; }
  .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 46px; padding: 10px 16px; border-radius: 10px; border: 0; background: #143263; color: #fff; font-size: 15px; font-weight: 700; text-decoration: none; cursor: pointer; }
  .btn-secondary { background: #fff; color: #143263; border: 1px solid #cbd5e1; }
  .notice { margin-bottom: 14px; padding: 12px 14px; border-radius: 10px; background: #e6f4ea; color: #137333; border: 1px solid #b7e0c4; font-weight: 700; text-align: center; }
  .sheet { background: #fff; border: 2px solid #111; border-radius: 14px; padding: 24px; }
  h1 { margin: 0 0 4px; font-size: 24px; text-align: center; }
  .sub { margin: 0 0 16px; text-align: center; font-size: 14px; font-weight: 700; color: #333; }
  .ref { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 26px; font-weight: 800; text-align: center; padding: 12px; border: 2px dashed #111; border-radius: 10px; margin: 12px 0; overflow-wrap: anywhere; }
  table { width: 100%; border-collapse: collapse; margin: 12px 0; font-size: 15px; }
  th, td { border: 1px solid #999; padding: 8px 10px; text-align: left; vertical-align: top; }
  th { width: 38%; background: #f0f0f0; }
  .qr { display: flex; justify-content: center; margin: 12px 0; }
  .qr canvas, .qr img { width: 150px; height: 150px; }
  ol { margin: 10px 0 0; padding-left: 22px; font-size: 14px; line-height: 1.5; }
  .note { margin-top: 14px; font-size: 12px; color: #333; border-top: 1px solid #999; padding-top: 10px; }
  @media print {
    body { background: #fff; }
    .wrap { max-width: none; padding: 0; }
    .top-actions, .notice { display: none !important; }
    .sheet { border-radius: 0; }
  }
</style>
</head>
<body>
<div class="wrap">
  <div class="top-actions">
    <a class="btn btn-secondary" href="dashboard.php<?= $ref !== "" ? "?ref=" . urlencode($ref) : "" ?>">&larr; Back</a>
    <button type="button" class="btn" onclick="window.print()">Print claim stub</button>
  </div>

  <?php if ($isNew): ?>
    <div class="notice">Request created. Print this claim stub and give it to the resident.</div>
  <?php endif; ?>

  <div class="sheet">
    <h1>CLAIM STUB / KATIBAYAN NG KAHILINGAN</h1>
    <p class="sub">Barangay Service Portal — Student capstone project (demo only)</p>
    <div class="ref"><?= h($ref) ?></div>
    <table>
      <tr><th>Name / Pangalan</th><td><?= h($name) ?></td></tr>
      <?php if ($guardianName !== ""): ?>
      <tr><th>Parent/Guardian / Magulang o Tagapag-alaga</th><td><?= h($guardianName . ($guardianRel !== "" ? " (" . $guardianRel . ")" : "") . ($guardianContact !== "" ? " — " . $guardianContact : "") . ($guardianConsentAt !== "" ? " · consent " . $guardianConsentAt : "")) ?></td></tr>
      <?php endif; ?>
      <tr><th>Document / Dokumento</th><td><?= h($docLabel) ?></td></tr>
      <?php if ($status !== "rejected" && $feeDisplay["en"] !== "" && ($hasFeeCols || $status === "pending")): ?>
      <tr><th>Fee / Bayarin</th><td><?= h($feeDisplay["en"] . " / " . $feeDisplay["fil"]) ?></td></tr>
      <?php endif; ?>
      <?php if ($orNumber !== ""): ?>
      <tr><th>OR No. / Blg. ng OR</th><td><?= h($orNumber) ?></td></tr>
      <?php endif; ?>
      <tr><th>Status / Estado</th><td><?= h($statusLabel) ?></td></tr>
      <tr><th>Date requested / Petsa</th><td><?= h($created) ?></td></tr>
      <?php if ($releasedAt !== ""): ?>
      <tr><th>Released / Naibigay</th><td><?= h($releasedAt . ($releasedBy !== "" ? " — " . $releasedBy : "")) ?></td></tr>
      <?php endif; ?>
      <?php if ($targetInfo["date"] !== ""): ?>
      <tr><th>Target release / Target na paglabas</th><td><?= h($targetInfo["en"] . " (" . $targetInfo["display"] . ") / " . $targetInfo["fil"] . " (" . $targetInfo["display"] . ")") ?></td></tr>
      <?php endif; ?>
      <tr><th>Office status / Estado ng opisina</th><td><?= h($officeLabel . ($officeNote !== "" ? " — " . $officeNote : "")) ?></td></tr>
    </table>
    <div class="qr" id="stub-qr" data-url="<?= h($trackUrl) ?>" aria-hidden="true"></div>
    <p class="sub" style="margin:0;">Scan to open Track Request (last name still needed) / I-scan para buksan ang Track Request (kailangan pa rin ang apelyido)</p>
    <ol>
      <li>Wait for staff review. / Hintayin ang pagsusuri ng staff.</li>
      <li>Check your status at the Track Request page using this reference number and your last name. / Tingnan ang estado sa Track Request gamit ang reference number at apelyido.</li>
      <li>Bring a valid ID and this claim stub when claiming your document. / Magdala ng valid ID at ang claim stub na ito kapag kukunin ang dokumento.</li>
    </ol>
    <p class="note">Keep this paper. If you lose it, ask barangay staff to print another one. / Itago ang papel na ito. Kung mawala, humingi ng tulong sa staff ng barangay para mag-print muli.</p>
  </div>
</div>
<script src="../assets/vendor/qrcode.min.js?v=20261225"></script>
<script>
(function () {
  var box = document.getElementById("stub-qr");
  if (!box || typeof window.QRCode !== "function") { return; }
  new window.QRCode(box, {
    text: box.getAttribute("data-url") || "",
    width: 150,
    height: 150
  });
})();
</script>
</body>
</html>
