<?php
date_default_timezone_set("Asia/Manila");

header("Content-Type: text/html; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("X-Robots-Tag: noindex, nofollow");
header("Referrer-Policy: no-referrer");

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/ratelimit.php";
require_once __DIR__ . "/config/schema.php";
require_once __DIR__ . "/config/settings.php";
require_once __DIR__ . "/config/document.php";
require_once __DIR__ . "/config/verification.php";

function verify_h(?string $value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function verify_date_text(string $value): string {
    $value = trim($value);
    if ($value === "" || str_starts_with($value, "0000-00-00")) {
        return "— / —";
    }
    try {
        return (new DateTime($value))->format("F j, Y");
    } catch (Throwable $e) {
        return "— / —";
    }
}

$settings = get_settings($pdo);
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay";
$columnsReady = verification_columns_ready($pdo);
$code = strtolower(trim(is_string($_GET["code"] ?? null) ? $_GET["code"] : ""));
$signature = strtolower(trim(is_string($_GET["sig"] ?? null) ? $_GET["sig"] : ""));
$key = verification_hmac_key($settings);
$result = null;
$tooMany = rl_too_many($pdo, "verify_ip", rl_ip(), 60, 600);
$setupPending = !$columnsReady || $key === "";

if ($tooMany) {
    http_response_code(429);
} else {
    rl_hit($pdo, "verify_ip", rl_ip());
    if (!$setupPending && verification_signature_ok($code, $signature, $key)) {
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM requests
                 WHERE verification_code = ? AND status = 'approved' AND document_type = ?
                 LIMIT 1"
            );
            $stmt->execute([$code, clearance_document_type()]);
            $candidate = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($candidate) {
                $signatory = trim((string) ($candidate["captain_signatory"] ?? ""));
                $storedFingerprint = trim((string) ($candidate["cert_document_hash"] ?? ""));
                $expectedFingerprint = verification_fingerprint($candidate, $signatory, $code, $key);
                if ($signatory !== ""
                    && preg_match('/^[a-f0-9]{64}$/', $storedFingerprint)
                    && hash_equals($storedFingerprint, $expectedFingerprint)) {
                    $result = $candidate;
                }
            }
        } catch (Throwable $e) {
            error_log("Certificate verification lookup failed: " . $e->getMessage());
        }
    }
}

$revoked = $result && trim((string) ($result["verification_revoked_at"] ?? "")) !== "";
$maskedName = $result
    ? verification_mask_name((string) ($result["first_name"] ?? ""), (string) ($result["last_name"] ?? ""))
    : "";
$issuedAt = $result
    ? trim((string) ($result["processed_at"] ?? "")) ?: trim((string) ($result["created_at"] ?? ""))
    : "";
$fingerprintShort = $result
    ? verification_fingerprint_short((string) ($result["cert_document_hash"] ?? ""))
    : "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Certificate Verification — <?= verify_h($barangayName) ?></title>
<link rel="stylesheet" href="assets/accessibility.css">
<style>
  :root {
    --bg:#f3f6f2; --surface:#fff; --ink:#17211a; --muted:#5c6b60; --line:#dbe4dc;
    --accent:#14532d; --ok-bg:#e9f5ec; --warn-bg:#fff7e6; --warn-line:#f0d29a;
    --warn-ink:#7a4b00; --bad-bg:#fdf1f1; --bad-line:#f1c4c4; --bad-ink:#8f1d1d;
    --radius:16px; --shadow:0 10px 30px rgba(20,50,30,.07);
  }
  * { box-sizing:border-box; }
  body { margin:0; padding:28px 16px 56px; background:var(--bg); color:var(--ink); font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif; }
  .wrap { max-width:650px; margin:0 auto; }
  .top { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:16px; }
  .brand { font-size:11.5px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; color:#8a6412; }
  .back { color:var(--muted); font-size:13px; }
  .card { padding:24px; border:1px solid var(--line); border-top:5px solid var(--accent); border-radius:var(--radius); background:var(--surface); box-shadow:var(--shadow); }
  .card-revoked,.card-invalid { border-top-color:#b91c1c; }
  .card-pending { border-top-color:#b45309; }
  .capstone-notice { margin-bottom:14px; padding:12px 14px; border:1px solid var(--warn-line); border-radius:12px; background:var(--warn-bg); color:var(--warn-ink); font-size:14px; font-weight:600; text-align:center; }
  .capstone-notice span { display:block; }
  .capstone-notice .fil { margin-top:4px; font-weight:500; }
  .pill { display:inline-flex; padding:5px 12px; border:1px solid var(--line); border-radius:999px; background:#f1f5f1; font-size:11.5px; font-weight:800; letter-spacing:.05em; text-transform:uppercase; }
  .pill-valid { border-color:#b7dfc2; background:var(--ok-bg); color:#166534; }
  .pill-revoked,.pill-invalid { border-color:var(--bad-line); background:var(--bad-bg); color:var(--bad-ink); }
  .pill-pending { border-color:var(--warn-line); background:var(--warn-bg); color:var(--warn-ink); }
  h1 { margin:12px 0 6px; color:var(--accent); font-size:clamp(24px,5vw,32px); line-height:1.15; }
  .card-revoked h1,.card-invalid h1 { color:var(--bad-ink); }
  p { color:var(--muted); }
  .details { display:grid; grid-template-columns:150px minmax(0,1fr); gap:10px 16px; margin:20px 0; }
  dt { color:var(--muted); font-size:12px; font-weight:800; letter-spacing:.04em; text-transform:uppercase; }
  dd { margin:0; overflow-wrap:anywhere; }
  .fil { display:block; }
  .fingerprint { font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-weight:800; letter-spacing:.05em; }
  .privacy { margin-bottom:0; padding:12px; border:1px solid var(--line); border-radius:10px; background:#f8faf8; font-size:13px; }
  .foot { margin-top:18px; color:var(--muted); font-size:12px; text-align:center; }
  @media(max-width:520px) { .card { padding:20px 18px; } .details { grid-template-columns:1fr; gap:3px; } dt { margin-top:8px; } }
</style>
</head>
<body>
<div class="wrap">
  <a class="skip-link" href="#main-content">Skip to main content</a>
  <div class="accessibility-bar" data-accessibility-controls role="group" aria-label="Accessibility preferences">
    <span>Text size <span data-text-size-value aria-live="polite">100%</span></span>
    <button type="button" data-scale="-1" aria-label="Decrease text size">A-</button>
    <button type="button" data-scale="1" aria-label="Increase text size">A+</button>
  </div>
  <header class="top">
    <span class="brand">Certificate Verification / Beripikasyon ng Sertipiko</span>
    <a class="back" href="index.html">Back to home / Bumalik sa home</a>
  </header>
  <div class="capstone-notice" role="note">
    <span><strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data. Do not enter real personal information.</span>
    <span class="fil" lang="fil"><strong>Proyekto ng estudyante.</strong> Hindi ito opisyal na website ng gobyerno. Demo lamang: gumamit ng sample data. Huwag maglagay ng tunay na personal na impormasyon.</span>
  </div>
  <main id="main-content" tabindex="-1">
    <?php if ($tooMany): ?>
    <section class="card card-pending" aria-live="polite">
      <span class="pill pill-pending">Try again later / Subukan muli mamaya</span>
      <h1>Too many attempts / Sobra-sobra ang mga pagsubok</h1>
      <p>Please wait a few minutes before scanning again. / Maghintay ng ilang minuto bago muling mag-scan.</p>
    </section>
    <?php elseif ($setupPending): ?>
    <section class="card card-pending">
      <span class="pill pill-pending">Not ready / Hindi pa handa</span>
      <h1>Verification is not enabled yet. / Hindi pa pinagana ang beripikasyon.</h1>
      <p>The database upgrade is needed before certificates can be checked online. / Kailangan muna ang database upgrade bago masuri online ang mga sertipiko.</p>
    </section>
    <?php elseif ($result): ?>
    <section class="card <?= $revoked ? "card-revoked" : "" ?>" aria-live="polite">
      <span class="pill <?= $revoked ? "pill-revoked" : "pill-valid" ?>">
        <?= $revoked ? "Revoked / Binawi" : "Valid certificate / Balidong sertipiko" ?>
      </span>
      <h1><?= $revoked ? "This clearance was revoked. / Binawi ang clearance na ito." : "Approved Barangay Clearance / Aprubadong Barangay Clearance" ?></h1>
      <p>
        <?= $revoked
          ? "This QR is no longer valid. Contact the barangay office for assistance. / Hindi na balido ang QR na ito. Makipag-ugnayan sa tanggapan ng barangay."
          : "This QR matches an approved Barangay Clearance. / Tumutugma ang QR na ito sa isang aprubadong Barangay Clearance." ?>
      </p>
      <?php if (($settings["watermark_enabled"] ?? "1") === "1"): ?>
      <p><strong>SAMPLE - NOT VALID:</strong> This record is a demo and is not an official issuance. / Demo ang rekord na ito at hindi opisyal na dokumento.</p>
      <?php endif; ?>
      <dl class="details">
        <dt>Document / Dokumento</dt>
        <dd>Barangay Clearance</dd>
        <dt>Holder / May hawak</dt>
        <dd><strong><?= verify_h($maskedName) ?></strong></dd>
        <dt>Date issued / Petsa ng paglabas</dt>
        <dd><?= verify_h(verify_date_text($issuedAt)) ?></dd>
        <dt>Fingerprint / Fingerprint</dt>
        <dd class="fingerprint"><?= verify_h($fingerprintShort) ?></dd>
      </dl>
      <p class="privacy">
        For privacy, this page does not show the holder's full name, address, birthdate, or revocation reason.
        <span class="fil" lang="fil">Para sa privacy, hindi ipinapakita rito ang buong pangalan, tirahan, petsa ng kapanganakan, o dahilan ng pagbawi.</span>
      </p>
    </section>
    <?php else: ?>
    <section class="card card-invalid" aria-live="polite">
      <span class="pill pill-invalid">Not verified / Hindi beripikado</span>
      <h1>No matching approved clearance found. / Walang nahanap na katugmang aprubadong clearance.</h1>
      <p>The QR may be incomplete, altered, or no longer active. Contact the barangay office if you need help. / Maaaring kulang, nabago, o hindi na aktibo ang QR. Makipag-ugnayan sa tanggapan ng barangay kung kailangan ng tulong.</p>
    </section>
    <?php endif; ?>
  </main>
  <footer class="foot">Barangay Clearance Request System — Student Capstone Project (Demo)</footer>
</div>
<script src="assets/accessibility.js" defer></script>
</body>
</html>
