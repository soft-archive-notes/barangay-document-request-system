<?php
// Public verification page for certificates issued by the barangay system.
// The QR code on a certificate opens this page with a 256-bit random code.
// It only shows details when the code belongs to an approved request.
date_default_timezone_set("Asia/Manila");

header("Content-Type: text/html; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("X-Robots-Tag: noindex, nofollow");
header("Referrer-Policy: no-referrer");

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/ratelimit.php";
require_once __DIR__ . "/config/schema.php";
require_once __DIR__ . "/config/verification.php";

function vh(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
}

$code = strtolower(trim((string) ($_GET["code"] ?? "")));
if (strlen($code) > 80) {
    $code = "";
}

$tooMany = false;
$result = null;
$settings = [];

try {
    $settings = get_settings($pdo);
} catch (Throwable $e) {
    error_log("Verification settings failed: " . $e->getMessage());
}
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay";
$watermarkEnabled = ($settings["watermark_enabled"] ?? "1") === "1";

if (rl_too_many($pdo, "verify_ip", rl_ip(), 60, 600)) {
    $tooMany = true;
    http_response_code(429);
} else {
    rl_hit($pdo, "verify_ip", rl_ip());
    if (verification_code_is_valid($code) && verification_columns_ready($pdo)) {
        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM requests WHERE verification_code = ? AND status = 'approved' LIMIT 1"
            );
            $stmt->execute([$code]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $verified = verification_ensure_for_request($pdo, (int) $row["id"]);
                $candidate = $verified ?? $row;
                $hash = trim((string) ($candidate["cert_document_hash"] ?? ""));
                if (verification_code_is_valid((string) ($candidate["verification_code"] ?? ""))
                    && preg_match('/^[a-f0-9]{64}$/', $hash)) {
                    $result = $candidate;
                }
            }
        } catch (Throwable $e) {
            error_log("Verification lookup failed: " . $e->getMessage());
            $result = null;
        }

        // If the code no longer matches a request, it may have been replaced
        // by a certificate edit. Check the edit history for the old code.
        if (!$result) {
            try {
                $cols = db_table_columns($pdo, "certificate_edits");
                if (in_array("old_verification_code", $cols, true)) {
                    $stmt = $pdo->prepare(
                        "SELECT r.*, ce.edited_at AS replaced_at, ce.reason AS replace_reason
                         FROM certificate_edits ce
                         JOIN requests r ON r.id = ce.request_id
                         WHERE ce.old_verification_code = ?
                         ORDER BY ce.edited_at DESC LIMIT 1"
                    );
                    $stmt->execute([$code]);
                    $replaced = $stmt->fetch(PDO::FETCH_ASSOC);
                    if ($replaced) {
                        $result = $replaced;
                        $result["_replaced"] = true;
                    }
                }
            } catch (Throwable $e) {
                error_log("Verification replacement lookup failed: " . $e->getMessage());
            }
        }
    }
}

$title = $result ? verification_document_title((string) ($result["document_type"] ?? "")) : "";
$holder = "";
$purpose = "";
$approvedText = "";
$fingerprint = "";
$fingerprintShort = "";
$signatory = "";
if ($result) {
    $holder = mb_strtoupper(implode(" ", array_filter([
        (string) ($result["first_name"] ?? ""),
        preg_match('/^(n[\/.]?a\.?|none|no middle name|wala|[-.]+)$/i', trim((string) ($result["middle_name"] ?? "")))
            ? ""
            : (string) ($result["middle_name"] ?? ""),
        (string) ($result["last_name"] ?? ""),
    ])), "UTF-8");
    $purpose = trim((string) ($result["purpose"] ?? ""));
    $details = trim((string) ($result["details"] ?? ""));
    if (strcasecmp($purpose, "Other") === 0 && $details !== "") {
        $purpose = $details;
    }
    $stamp = trim((string) ($result["processed_at"] ?? ""));
    if ($stamp === "") {
        $stamp = trim((string) ($result["created_at"] ?? ""));
    }
    if ($stamp !== "") {
        try {
            $approvedText = (new DateTime($stamp))->format("F j, Y g:i A");
        } catch (Throwable $e) {
            $approvedText = $stamp;
        }
    }
    $fingerprint = trim((string) ($result["cert_document_hash"] ?? ""));
    $fingerprintShort = verification_fingerprint_short($fingerprint);
    $signatory = trim((string) ($result["captain_signatory"] ?? ""));
    if ($signatory === "") {
        $signatory = trim((string) ($settings["captain_name"] ?? ""));
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?= $result ? "Verified Digital Copy" : "Certificate Verification" ?> — <?= vh($barangayName) ?></title>
<style>
  :root {
    --bg: #f3f6f2; --surface: #ffffff; --ink: #17211a; --muted: #5c6b60;
    --line: #dbe4dc; --accent: #14532d; --accent-soft: #e9f5ec;
    --warn-bg: #fff7e6; --warn-line: #f0d29a; --warn-ink: #7a4b00;
    --bad-bg: #fdf1f1; --bad-line: #f1c4c4; --bad-ink: #8f1d1d;
    --radius: 16px; --shadow: 0 10px 30px rgba(20, 50, 30, 0.07);
  }
  * { box-sizing: border-box; }
  body {
    margin: 0; padding: 28px 16px 56px; background: var(--bg); color: var(--ink);
    font: 15px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
  }
  .wrap { max-width: 700px; margin: 0 auto; }
  .top { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
  .brand { font-size: 11.5px; font-weight: 800; letter-spacing: 0.09em; text-transform: uppercase; color: #8a6412; }
  .barangay { font-size: 13px; color: var(--muted); }
  .card { background: var(--surface); border: 1px solid var(--line); border-radius: var(--radius); padding: 26px; box-shadow: var(--shadow); margin-bottom: 16px; }
  .verified-card { border-top: 5px solid #15803d; }
  .not-card { border-top: 5px solid #b91c1c; }
  .pill { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; font-size: 11.5px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; }
  .pill-ok { background: var(--accent-soft); color: #166534; border: 1px solid #b7dfc2; }
  .pill-bad { background: var(--bad-bg); color: var(--bad-ink); border: 1px solid var(--bad-line); }
  .pill-warn { background: var(--warn-bg); color: var(--warn-ink); border: 1px solid var(--warn-line); }
  h1 { margin: 12px 0 4px; font-size: clamp(24px, 5vw, 32px); line-height: 1.15; color: var(--accent); }
  .not-card h1 { color: var(--bad-ink); }
  .subtitle { margin: 0 0 18px; color: var(--muted); font-size: 15px; }
  .sample-note { margin: 0 0 18px; padding: 12px 14px; border-radius: 12px; background: var(--warn-bg); border: 1px solid var(--warn-line); color: var(--warn-ink); font-size: 14px; font-weight: 600; }
  dl { display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 12px 18px; margin: 0 0 20px; }
  dt { font-size: 12px; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: var(--muted); padding-top: 2px; }
  dd { margin: 0; font-size: 15px; overflow-wrap: anywhere; }
  .ref { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-weight: 700; }
  .fingerprint { display: inline-block; margin-bottom: 4px; padding: 3px 8px; border-radius: 7px; background: #f1f5f1; border: 1px solid var(--line); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 15px; font-weight: 800; letter-spacing: 0.06em; }
  .hash { display: block; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 11.5px; line-height: 1.45; color: var(--muted); word-break: break-all; }
  .statement { margin: 0 0 12px; padding: 14px 16px; border-radius: 12px; background: var(--accent-soft); border: 1px solid #c6e3ce; color: #174526; font-size: 14.5px; }
  .note { margin: 0; font-size: 12.5px; color: var(--muted); }
  .foot { text-align: center; font-size: 12px; color: var(--muted); margin-top: 18px; }
  @media (max-width: 560px) {
    .card { padding: 20px 18px; }
    dl { grid-template-columns: 1fr; gap: 2px; }
    dt { margin-top: 10px; }
  }
  .capstone-notice{margin:0 0 14px;padding:12px 14px;border-radius:var(--radius);background:#fff6e0;color:#8a5300;border:1px solid #f2d18b;font-size:14px;font-weight:600;text-align:center}
</style>
</head>
<body>
<div class="wrap">
  <div class="top">
    <div class="brand">Certificate Verification (Capstone Demo)</div>
    <div class="barangay"><?= vh($barangayName) ?></div>
  </div>

  <div class="capstone-notice">
    <strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data.
  </div>

  <?php if ($tooMany): ?>
  <section class="card not-card">
    <span class="pill pill-warn">Please try again later</span>
    <h1>Too many verification attempts</h1>
    <p class="subtitle">This verification page has received too many requests from your network. Please wait a few minutes, then scan the QR code again.</p>
    <p class="note">If you need urgent confirmation, contact the barangay office directly.</p>
  </section>
  <?php elseif ($result): ?>
  <section class="card verified-card">
    <?php if (!empty($result["_replaced"])): ?>
    <span class="pill pill-warn">Replaced / Outdated</span>
    <h1>Certificate Corrected</h1>
    <p class="subtitle">This verification code belongs to an earlier version of <?= vh($title) ?>. The certificate has been corrected and re-issued; the old QR code is no longer valid.</p>
    <?php if (!empty($result["replaced_at"])): ?>
    <p class="note">Replaced on <?= vh($result["replaced_at"]) ?><?php if (!empty($result["replace_reason"])): ?> — <?= vh($result["replace_reason"]) ?><?php endif; ?>.</p>
    <?php endif; ?>
    <?php else: ?>
    <span class="pill pill-ok">&#10003; Verified Digital Copy</span>
    <h1>Approved <?= vh($title) ?></h1>
    <p class="subtitle">This certificate matches an approved record in the <?= vh($barangayName) ?> document system.</p>
    <?php endif; ?>

    <?php if ($watermarkEnabled): ?>
    <p class="sample-note">SAMPLE - NOT VALID: This record is part of a demonstration or test copy and is not an official issuance.</p>
    <?php endif; ?>

    <dl>
      <dt>Document</dt>
      <dd><?= vh($title) ?></dd>

      <dt>Reference No.</dt>
      <dd class="ref"><?= vh($result["request_number"] ?? "") ?></dd>

      <dt>Issued to</dt>
      <dd><strong><?= vh($holder) ?></strong></dd>

      <dt>Purpose</dt>
      <dd><?= vh($purpose) ?></dd>

      <dt>Date approved</dt>
      <dd><?= vh($approvedText) ?></dd>

      <dt>Signatory</dt>
      <dd><strong><?= vh($signatory) ?></strong><br>Punong Barangay</dd>

      <dt>Document fingerprint</dt>
      <dd>
        <span class="fingerprint"><?= vh($fingerprintShort) ?></span>
        <span class="hash">SHA-256: <?= vh($fingerprint) ?></span>
      </dd>
    </dl>

    <p class="statement">This e-copy was verified and issued under the authority of the Punong Barangay. The short fingerprint printed on the certificate must match the fingerprint shown on this page.</p>
    <p class="note">For privacy, this page shows only the details needed to verify the certificate. It does not show the holder's address, birthdate, or contact details. Do not rely on a certificate whose printed fingerprint does not match this page, or that shows different details from the record above.</p>
  </section>
  <?php else: ?>
  <section class="card not-card">
    <span class="pill pill-bad">Not verified</span>
    <h1>No matching approved certificate found.</h1>
    <p class="subtitle">The verification code is missing, invalid, or does not belong to an approved certificate. Check that you scanned the complete QR code and try again.</p>
    <p class="note">For your privacy and the holder's privacy, this page does not confirm whether a name or reference number exists. If you believe this is a mistake, contact the barangay office directly.</p>
  </section>
  <?php endif; ?>

  <div class="foot">This page checks the barangay digital record. Keep the certificate and its QR code intact.</div>
</div>
</body>
</html>
