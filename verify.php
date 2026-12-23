<?php
// Public verification page for certificates issued by the barangay system.
// The QR code on a certificate opens this page with a 256-bit random code
// (newer codes also carry an HMAC signature). It shows only minimal,
// privacy-safe status: Valid / Expired / Revoked / Replaced, document type,
// masked name, issue date, expiry date, and the short fingerprint.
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

function vdate(?string $stamp, string $format = "F j, Y"): string {
    $stamp = trim((string) $stamp);
    if ($stamp === "" || strpos($stamp, "0000-00-00") === 0) {
        return "";
    }
    try {
        return (new DateTime($stamp, new DateTimeZone("Asia/Manila")))->format($format);
    } catch (Throwable $e) {
        return $stamp;
    }
}

$code = strtolower(trim((string) ($_GET["code"] ?? "")));
if (strlen($code) > 80) {
    $code = "";
}
$sig = strtolower(trim((string) ($_GET["sig"] ?? "")));
if (strlen($sig) > 80) {
    $sig = "";
}

$tooMany = false;
$result = null;
$tombstone = null;
$settings = [];

try {
    $settings = get_settings($pdo);
} catch (Throwable $e) {
    error_log("Verification settings failed: " . $e->getMessage());
}
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay";
$watermarkEnabled = ($settings["watermark_enabled"] ?? "1") === "1";
$hmacKey = verification_hmac_key($settings);

if (rl_too_many($pdo, "verify_ip", rl_ip(), 60, 600)) {
    $tooMany = true;
    http_response_code(429);
} else {
    rl_hit($pdo, "verify_ip", rl_ip());
    $codeOk = verification_code_is_valid($code) && verification_signature_ok($code, $sig, $hmacKey);
    if ($codeOk && verification_columns_ready($pdo)) {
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
    // Purged requests leave a minimal tombstone so old QR codes still show
    // Expired / Revoked / Valid instead of a generic failure.
    if ($codeOk && !$result && verification_tombstones_ready($pdo)) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM verification_tombstones WHERE code = ? LIMIT 1");
            $stmt->execute([$code]);
            $tomb = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($tomb) {
                $tombstone = $tomb;
            }
        } catch (Throwable $e) {
            error_log("Verification tombstone lookup failed: " . $e->getMessage());
        }
    }
}

$state = "";
$title = "";
$maskedName = "";
$issuedText = "";
$expiryText = "";
$fingerprintShort = "";
$replacedAtText = "";
$archiveNote = false;

if ($result) {
    $state = verification_status_from_row($result, !empty($result["_replaced"]));
    $title = verification_document_title((string) ($result["document_type"] ?? ""));
    $maskedName = verification_mask_name((string) ($result["first_name"] ?? ""), (string) ($result["last_name"] ?? ""));
    $stamp = trim((string) ($result["processed_at"] ?? ""));
    if ($stamp === "" || strpos($stamp, "0000-00-00") === 0) {
        $stamp = trim((string) ($result["created_at"] ?? ""));
    }
    $issuedText = vdate($stamp);
    $expiryText = vdate((string) ($result["verification_expires_at"] ?? ""));
    $hash = trim((string) ($result["cert_document_hash"] ?? ""));
    if (preg_match('/^[a-f0-9]{64}$/', $hash)) {
        $fingerprintShort = verification_fingerprint_short($hash);
    }
    if (!empty($result["_replaced"]) && !empty($result["replaced_at"])) {
        $replacedAtText = vdate((string) $result["replaced_at"]);
    }
} elseif ($tombstone) {
    $archiveNote = true;
    $tombStatus = (string) ($tombstone["status"] ?? "valid");
    if (in_array($tombStatus, ["revoked", "replaced", "expired"], true)) {
        $state = $tombStatus;
    } else {
        $state = verification_status_from_row([
            "verification_revoked_at" => $tombstone["revoked_at"] ?? "",
            "verification_expires_at" => $tombstone["expires_at"] ?? "",
        ]);
    }
    $title = verification_document_title((string) ($tombstone["document_type"] ?? ""));
    $maskedName = (string) ($tombstone["masked_name"] ?? "");
    $issuedText = vdate((string) ($tombstone["issued_at"] ?? ""));
    $expiryText = vdate((string) ($tombstone["expires_at"] ?? ""));
}

$stateLabels = [
    "valid" => ["Valid certificate", "Balidong sertipiko", "pill-ok", "&#10003;"],
    "expired" => ["Expired", "Nag-expire", "pill-warn", "!"],
    "revoked" => ["Revoked", "Binawi", "pill-bad", "&#10005;"],
    "replaced" => ["Replaced / Outdated", "Napalitan / Luma na", "pill-warn", "!"],
];
$label = $stateLabels[$state] ?? $stateLabels["valid"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?= ($state !== "" ? "Certificate Verification" : "Certificate Verification") ?> — <?= vh($barangayName) ?></title>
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
  .card-valid { border-top: 5px solid #15803d; }
  .card-expired, .card-replaced { border-top: 5px solid #b45309; }
  .card-revoked, .card-not { border-top: 5px solid #b91c1c; }
  .pill { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; font-size: 11.5px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; }
  .pill-ok { background: var(--accent-soft); color: #166534; border: 1px solid #b7dfc2; }
  .pill-bad { background: var(--bad-bg); color: var(--bad-ink); border: 1px solid var(--bad-line); }
  .pill-warn { background: var(--warn-bg); color: var(--warn-ink); border: 1px solid var(--warn-line); }
  h1 { margin: 12px 0 6px; font-size: clamp(24px, 5vw, 32px); line-height: 1.15; color: var(--accent); }
  .card-revoked h1, .card-not h1 { color: var(--bad-ink); }
  .card-expired h1, .card-replaced h1 { color: var(--warn-ink); }
  .subtitle { margin: 0 0 6px; color: var(--muted); font-size: 15px; }
  .subtitle .fil { display: block; font-size: 13.5px; color: var(--muted); }
  .sample-note { margin: 14px 0 0; padding: 12px 14px; border-radius: 12px; background: var(--warn-bg); border: 1px solid var(--warn-line); color: var(--warn-ink); font-size: 14px; font-weight: 600; }
  dl { display: grid; grid-template-columns: 170px minmax(0, 1fr); gap: 12px 18px; margin: 18px 0 20px; }
  dt { font-size: 12px; font-weight: 800; letter-spacing: 0.05em; text-transform: uppercase; color: var(--muted); padding-top: 2px; }
  dt .fil { display: block; font-weight: 600; letter-spacing: 0; text-transform: none; font-size: 11.5px; }
  dd { margin: 0; font-size: 15px; overflow-wrap: anywhere; }
  .fingerprint { display: inline-block; padding: 3px 8px; border-radius: 7px; background: #f1f5f1; border: 1px solid var(--line); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 15px; font-weight: 800; letter-spacing: 0.06em; }
  .statement { margin: 0 0 10px; padding: 14px 16px; border-radius: 12px; background: var(--accent-soft); border: 1px solid #c6e3ce; color: #174526; font-size: 14.5px; }
  .statement .fil { display: block; margin-top: 4px; font-size: 13.5px; }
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
    <div class="brand">Certificate Verification</div>
    <div class="barangay"><?= vh($barangayName) ?></div>
  </div>

  <div class="capstone-notice">
    <strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data. Do not enter real personal information.
  </div>

  <?php if ($tooMany): ?>
  <section class="card card-not">
    <span class="pill pill-warn">Please try again later</span>
    <h1>Too many verification attempts</h1>
    <p class="subtitle">This verification page has received too many requests from your network. Please wait a few minutes, then scan the QR code again.</p>
    <p class="note">If you need urgent confirmation, contact the barangay office directly.</p>
  </section>
  <?php elseif ($state !== ""): ?>
  <section class="card card-<?= vh($state) ?>">
    <span class="pill <?= $label[2] ?>"><?= $label[3] ?> <?= vh($label[0]) ?></span>
    <h1><?= vh($title) ?></h1>
    <p class="subtitle">
      <?php if ($state === "valid"): ?>
        This certificate matches an approved record in the <?= vh($barangayName) ?> document system.
        <span class="fil" lang="fil">Tumutugma ang sertipikong ito sa isang aprubadong rekord sa sistema ng dokumento ng <?= vh($barangayName) ?>.</span>
      <?php elseif ($state === "expired"): ?>
        The verification period for this certificate has ended. Ask the barangay office for a new copy.
        <span class="fil" lang="fil">Tapos na ang panahon ng pagpapatunay para sa sertipikong ito. Humingi ng bagong kopya sa opisina ng barangay.</span>
      <?php elseif ($state === "revoked"): ?>
        This certificate has been revoked by the barangay office and is no longer valid.
        <span class="fil" lang="fil">Binawi na ng opisina ng barangay ang sertipikong ito at hindi na ito balido.</span>
      <?php else: ?>
        This code belongs to an earlier version of the certificate. It has been corrected and re-issued; the old QR code is no longer valid.
        <span class="fil" lang="fil">Ang code na ito ay para sa lumang bersyon ng sertipiko. Naitama at muling inilabas ito; hindi na balido ang lumang QR code.</span>
      <?php endif; ?>
    </p>

    <?php if ($watermarkEnabled): ?>
    <p class="sample-note">SAMPLE - NOT VALID: This record is part of a demonstration or test copy and is not an official issuance.</p>
    <?php endif; ?>

    <dl>
      <dt>Document <span class="fil" lang="fil">Dokumento</span></dt>
      <dd><?= vh($title) ?></dd>

      <dt>Holder <span class="fil" lang="fil">May hawak</span></dt>
      <dd><strong><?= vh($maskedName) ?></strong></dd>

      <dt>Date issued <span class="fil" lang="fil">Petsa ng paglabas</span></dt>
      <dd><?= vh($issuedText !== "" ? $issuedText : "—") ?></dd>

      <dt>Valid until <span class="fil" lang="fil">Balid hanggang</span></dt>
      <dd><?= vh($expiryText !== "" ? $expiryText : "No expiry") ?></dd>

      <?php if ($fingerprintShort !== "" && $state !== "replaced"): ?>
      <dt>Short fingerprint <span class="fil" lang="fil">Maikling fingerprint</span></dt>
      <dd><span class="fingerprint"><?= vh($fingerprintShort) ?></span></dd>
      <?php endif; ?>
    </dl>

    <?php if ($state === "replaced" && $replacedAtText !== ""): ?>
      <p class="note">Replaced on <?= vh($replacedAtText) ?>.</p>
    <?php endif; ?>
    <?php if ($archiveNote): ?>
      <p class="note">The original request details were archived after the retention period; this minimal verification record remains.</p>
    <?php endif; ?>

    <p class="statement">
      This page shows only the status needed to verify the certificate: result, document type, masked holder name, issue date, expiry date, and short fingerprint. It does not show the full name, purpose, address, birthdate, signatory, or contact details.
      <span class="fil" lang="fil">Ipinapakita lamang sa pahinang ito ang kailangan upang mapatunayan ang sertipiko: resulta, uri ng dokumento, nakubliang pangalan, petsa ng paglabas, petsa ng pag-expire, at maikling fingerprint. Hindi ipinapakita ang buong pangalan, layunin, address, kaarawan, pumirma, o contact details.</span>
    </p>
  </section>
  <?php else: ?>
  <section class="card card-not">
    <span class="pill pill-bad">Not verified</span>
    <h1>No matching certificate found.</h1>
    <p class="subtitle">
      The verification code is missing, invalid, or does not match a valid certificate. Check that you scanned the complete QR code and try again.
      <span class="fil" lang="fil">Nawawala, hindi balido, o hindi tumutugma ang verification code sa isang balidong sertipiko. Siguraduhing kumpleto ang na-scan na QR code at subukang muli.</span>
    </p>
    <p class="note">For privacy, this page does not confirm whether a name or reference number exists. If you believe this is a mistake, contact the barangay office directly.</p>
  </section>
  <?php endif; ?>

  <div class="foot">This page checks the barangay digital record. Keep the certificate and its QR code intact.</div>
</div>
</body>
</html>
