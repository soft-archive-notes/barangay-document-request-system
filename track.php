<?php
date_default_timezone_set("Asia/Manila");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("X-Robots-Tag: noindex, nofollow");

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/ratelimit.php";
require_once __DIR__ . "/config/office.php";
require_once __DIR__ . "/config/schema.php";
require_once __DIR__ . "/config/settings.php";
require_once __DIR__ . "/config/processing.php";
require_once __DIR__ . "/config/fees.php";

function track_h(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
}

$docLabels = [
    "indigency"  => ["Certificate of Indigency", "Katibayan ng Indigency"],
    "clearance"  => ["Barangay Clearance", "Barangay Clearance"],
    "residency"  => ["Certificate of Residency", "Katibayan ng Paninirahan"],
    "business"   => ["Business Clearance", "Business Clearance"],
    "good_moral" => ["Certificate of Good Moral Character", "Katibayan ng Magandang Asal"],
    "jobseeker"  => ["First-Time Jobseeker Certification", "Sertipikasyon para sa Unang Beses na Jobseeker"],
    "cedula"     => ["Cedula Certification", "Sertipikasyon para sa Cedula"],
];

$refInput = strtoupper(preg_replace('/\s+/', '', trim((string) ($_GET["ref"] ?? ""))));
$refInput = mb_substr($refInput, 0, 40);
$surnameInput = "";
$error = "";
$errorFil = "";
$result = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $refInput = strtoupper(preg_replace('/\s+/', '', trim((string) ($_POST["ref"] ?? ""))));
    $refInput = mb_substr($refInput, 0, 40);
    $surnameInput = trim((string) ($_POST["last_name"] ?? ""));

    if (rl_too_many($pdo, "track_ip", rl_ip(), 10, 600)) {
        $error = "Too many tracking attempts. Please wait a few minutes and try again.";
        $errorFil = "Masyadong maraming pagsubok. Maghintay ng ilang minuto at subukang muli.";
    } else {
        rl_hit($pdo, "track_ip", rl_ip());
        if (!preg_match('/^IND-\d{8}-[A-Z0-9]{6}$/', $refInput)
            || $surnameInput === ""
            || mb_strlen($surnameInput) > 100) {
            $error = "Please enter a valid reference number and the last name used in the request.";
            $errorFil = "Pakilagay ang tamang reference number at ang apelyido na ginamit sa kahilingan.";
        } else {
            try {
                $columns = db_table_columns($pdo, "requests");
                $fields = ["request_number", "last_name", "document_type", "status", "created_at"];
                foreach ([
                    "remarks", "processed_at",
                    "fee_amount", "fee_exempt", "exemption_code", "or_number",
                    "released_at", "released_by",
                ] as $col) {
                    if (in_array($col, $columns, true)) {
                        $fields[] = $col;
                    }
                }
                $sql = "SELECT " . implode(", ", $fields) . " FROM requests
                        WHERE request_number = ? AND LOWER(last_name) = LOWER(?) LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$refInput, $surnameInput]);
                $row = $stmt->fetch();
                if ($row) {
                    $result = $row;
                } else {
                    $error = "No matching request found. Check your reference number and last name.";
                    $errorFil = "Walang nahanap na kahilingan. Tingnan muli ang reference number at apelyido.";
                }
            } catch (Throwable $e) {
                error_log("Tracking lookup failed: " . $e->getMessage());
                $error = "We could not check that request right now. Please try again later.";
                $errorFil = "Hindi namin masuri ang kahilingang iyon ngayon. Pakisubukang muli mamaya.";
            }
        }
    }
}

try {
    $office = get_office_status($pdo);
} catch (Throwable $e) {
    $office = ["status" => "open", "note" => "", "updated_by" => "", "updated_at" => ""];
}
$officeStatus = (string) ($office["status"] ?? "open");
$officeNote = (string) ($office["note"] ?? "");
$officeLabel = $officeStatus === "closed" ? "Closed" : ($officeStatus === "limited" ? "Limited" : "Open");
$officeLabelFil = $officeStatus === "closed" ? "Sarado" : ($officeStatus === "limited" ? "Limitado" : "Bukas");
$pillClass = $officeStatus === "closed" ? "pill-closed" : ($officeStatus === "limited" ? "pill-limited" : "pill-open");

$statusCopy = [
    "pending" => [
        "Under review", "Your request is waiting for staff review.",
        "Sinusuri", "Naghihintay pa ng pagsusuri ng staff ang iyong kahilingan."
    ],
    "approved" => [
        "Approved", "Your request has been approved. Please follow any remarks below for claiming.",
        "Aprubado", "Aprubado na ang iyong kahilingan. Sundin ang mga paalala sa ibaba para sa pagkuha."
    ],
    "rejected" => [
        "Not approved", "Your request was not approved. Please contact the barangay office for details.",
        "Hindi aprubado", "Hindi aprubado ang iyong kahilingan. Makipag-ugnayan sa opisina ng barangay para sa detalye."
    ],
];
$status = $result ? strtolower((string) ($result["status"] ?? "pending")) : "";
$statusInfo = $statusCopy[$status] ?? $statusCopy["pending"];
$posted = ($_SERVER["REQUEST_METHOD"] === "POST");
$rememberChecked = !empty($_POST["remember_device"]);
$docPair = $result ? ($docLabels[$result["document_type"] ?? ""] ?? ["Barangay Document", "Dokumento ng Barangay"]) : ["", ""];

$targetInfo = null;
$surveyUrl = "";
$feeDisplay = null;
$trackOr = "";
$trackReleased = "";
$trackReleasedBy = "";
if ($result) {
    $trackSettings = [];
    try {
        $trackSettings = get_settings($pdo);
        $targetInfo = processing_target_info(
            $trackSettings,
            (string) ($result["created_at"] ?? ""),
            (string) ($result["document_type"] ?? ""),
            $status
        );
        $surveyUrl = trim((string) ($trackSettings["survey_url"] ?? ""));
    } catch (Throwable $e) {
        error_log("Track settings failed: " . $e->getMessage());
    }
    $feeDisplay = fee_request_display($result, $trackSettings);
    $trackOr = trim((string) ($result["or_number"] ?? ""));
    $trackReleased = trim((string) ($result["released_at"] ?? ""));
    $trackReleasedBy = trim((string) ($result["released_by"] ?? ""));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Track a Request — Barangay Document Request</title>
<link rel="stylesheet" href="assets/portal.css?v=20261225">
<style>
  :root {
    --bg: #f5f7fa; --surface: #fff; --subtle: #f0f3f8; --text: #111827; --muted: #5b6475;
    --border: #e5e9f0; --accent: #13294b; --open-bg: #e7f6ec; --open-fg: #156936;
    --limited-bg: #fff6e0; --limited-fg: #8a5300; --closed-bg: #fdecec; --closed-fg: #a61b1b;
    --radius: 16px; --shadow: 0 8px 28px rgba(17, 24, 39, 0.05);
  }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif; background: var(--bg); color: var(--text); line-height: 1.55; }
  .container { max-width: 680px; margin: 0 auto; padding: 20px 18px 64px; }
  .topbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; }
  .brand-tag { font-size: calc(11.5px * var(--portal-ts, 1)); font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #b45309; }
  .nav-link { font-size: calc(13.5px * var(--portal-ts, 1)); font-weight: 600; color: var(--muted); text-decoration: none; padding: 10px 14px; min-height: 44px; display: inline-flex; align-items: center; border-radius: 999px; background: var(--surface); border: 1px solid var(--border); }
  .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 22px; box-shadow: var(--shadow); margin-bottom: 16px; }
  h1 { margin: 4px 0 8px; font-size: clamp(calc(25px * var(--portal-ts, 1)), 6vw, calc(32px * var(--portal-ts, 1))); line-height: 1.15; color: var(--accent); }
  h2 { margin: 0 0 8px; font-size: calc(20px * var(--portal-ts, 1)); color: var(--accent); }
  p { margin: 0 0 12px; }
  .muted { color: var(--muted); font-size: calc(14.5px * var(--portal-ts, 1)); }
  label { display: block; font-size: calc(14px * var(--portal-ts, 1)); font-weight: 600; margin-bottom: 6px; }
  .field { margin-bottom: 14px; }
  input[type="text"] { width: 100%; border: 1px solid #b8c2d1; border-radius: 10px; padding: 12px 13px; font-size: max(16px, calc(15px * var(--portal-ts, 1))); font-family: inherit; color: var(--text); min-height: 48px; }
  input[type="text"]:focus { outline: 3px solid #b45309; outline-offset: 2px; border-color: var(--accent); }
  input[aria-invalid="true"] { border-color: #a61b1b; }
  button, .btn { display: inline-flex; justify-content: center; align-items: center; border: 0; border-radius: 10px; font-size: calc(15px * var(--portal-ts, 1)); font-weight: 600; padding: 13px 18px; min-height: 48px; cursor: pointer; text-decoration: none; background: var(--accent); color: #fff; }
  button { width: 100%; }
  .btn-secondary { background: var(--subtle); color: var(--text); border: 1px solid var(--border); }
  .alert { border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: calc(14px * var(--portal-ts, 1)); font-weight: 600; }
  .alert-error { background: var(--closed-bg); color: var(--closed-fg); }
  .pill { display: inline-flex; padding: 4px 11px; border-radius: 999px; font-size: calc(12px * var(--portal-ts, 1)); font-weight: 700; letter-spacing: 0.03em; text-transform: uppercase; }
  .pill-open { background: var(--open-bg); color: var(--open-fg); }
  .pill-limited { background: var(--limited-bg); color: var(--limited-fg); }
  .pill-closed { background: var(--closed-bg); color: var(--closed-fg); }
  .status-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 6px; }
  .ref { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; font-size: calc(17px * var(--portal-ts, 1)); color: var(--accent); overflow-wrap: anywhere; }
  .status-box { border-radius: 12px; padding: 14px; margin-top: 12px; border: 1px solid var(--border); background: var(--subtle); }
  .status-box.approved { background: var(--open-bg); color: var(--open-fg); border-color: #b7e0c4; }
  .status-box.rejected { background: var(--closed-bg); color: var(--closed-fg); border-color: #fecaca; }
  .status-box.pending { background: var(--limited-bg); color: var(--limited-fg); border-color: #f2d18b; }
  .status-box strong { display: block; font-size: calc(18px * var(--portal-ts, 1)); margin-bottom: 3px; }
  .remarks { margin-top: 12px; padding: 11px 13px; border-radius: 10px; background: var(--surface); border: 1px solid var(--border); color: var(--text); font-size: calc(14.5px * var(--portal-ts, 1)); overflow-wrap: anywhere; }
  .meta { font-size: calc(13.5px * var(--portal-ts, 1)); color: var(--muted); margin-top: 10px; }
  .target-line.overdue { color: #a61b1b; font-weight: 700; }
  .privacy { font-size: calc(12.5px * var(--portal-ts, 1)); color: var(--muted); margin-top: 12px; }
  .capstone-notice { margin: 0 0 14px; padding: 12px 14px; border-radius: 10px; background: #fff6e0; color: #8a5300; border: 1px solid #f2d18b; font-size: calc(14px * var(--portal-ts, 1)); font-weight: 600; text-align: center; }
  .hint { display: block; font-size: calc(13px * var(--portal-ts, 1)); color: var(--muted); margin-top: 6px; font-weight: 400; }
  .check-label { display: flex; align-items: flex-start; gap: 10px; font-weight: 600; line-height: 1.45; margin: 4px 0 10px; }
  .check-label input[type="checkbox"] { width: 22px; height: 22px; margin: 2px 0 0; flex: none; accent-color: var(--accent); }
  .warn-text { margin: 6px 0 14px; color: #8a5300; background: var(--limited-bg); border: 1px solid #f2d18b; border-radius: 8px; padding: 8px 10px; font-size: calc(12.5px * var(--portal-ts, 1)); font-weight: 600; }
  .help-details { border: 1px solid #d7e2f5; background: #f7faff; border-radius: 12px; padding: 12px 14px; margin: 12px 0 0; font-size: calc(13.5px * var(--portal-ts, 1)); }
  .help-details summary { cursor: pointer; font-weight: 700; color: var(--accent); min-height: 32px; }
  .help-details ul { margin: 10px 0 0; padding-left: 20px; }
  .saved-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 14px; border-radius: 10px; background: #eef4ff; border: 1px solid #c9d7ee; margin-bottom: 14px; font-size: calc(13.5px * var(--portal-ts, 1)); }
  .saved-bar[hidden] { display: none; }
  .saved-bar p { margin: 0; flex: 1 1 180px; }
  .saved-bar button { width: auto; min-height: 40px; padding: 8px 12px; font-size: calc(13px * var(--portal-ts, 1)); }
  .ref-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
  .ref-row .btn { width: auto; min-height: 40px; padding: 8px 12px; font-size: calc(13px * var(--portal-ts, 1)); }
  .help-card ul { margin: 10px 0 0; padding-left: 20px; font-size: calc(14px * var(--portal-ts, 1)); }
  .help-card li { margin-bottom: 6px; }
  .help-card a { color: var(--accent); font-weight: 700; }
</style>
</head>
<body data-lang="bilingual" data-text-size="0">
<div class="container">
  <header class="topbar">
    <span class="brand-tag">Barangay Service Portal</span>
    <span style="display:flex; gap:8px; flex-wrap:wrap;">
      <a class="nav-link" href="index.html"><span class="lbl-en">Request Form</span><span class="lbl-fil" lang="fil">Form ng Kahilingan</span></a>
      <a class="nav-link" href="staff/login.php"><span class="lbl-en">Staff Portal</span><span class="lbl-fil" lang="fil">Staff Portal</span></a>
    </span>
  </header>

  <div class="pref-bar" role="group" aria-label="Display options">
    <div class="pref-group">
      <span class="pref-label">Language</span>
      <button type="button" class="pref-btn" data-lang-choice="bilingual">Bilingual</button>
      <button type="button" class="pref-btn" data-lang-choice="en">English</button>
      <button type="button" class="pref-btn" data-lang-choice="fil">Filipino</button>
    </div>
    <div class="pref-group">
      <span class="pref-label">Text size</span>
      <button type="button" class="pref-btn" data-ts-step="-1" aria-label="Decrease text size">A-</button>
      <span data-ts-label>Normal / Karaniwan</span>
      <button type="button" class="pref-btn" data-ts-step="1" aria-label="Increase text size">A+</button>
    </div>
  </div>

  <div class="capstone-notice bi-block">
    <span class="lbl-en"><strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data. Do not enter real personal information.</span>
    <span class="lbl-fil" lang="fil"><strong>Proyekto ng estudyante.</strong> Hindi ito opisyal na website ng gobyerno. Demo lamang: gumamit ng sample data. Huwag maglagay ng tunay na personal na impormasyon.</span>
  </div>

  <section class="card">
    <h1><span class="lbl-en">Track a Request</span><span class="lbl-fil" lang="fil">Subaybayan ang Kahilingan</span></h1>
    <p class="muted bi-block">
      <span class="lbl-en">Enter the reference number from your claim stub and the last name you used in the request.</span>
      <span class="lbl-fil" lang="fil">Ilagay ang reference number mula sa iyong claim stub at ang apelyido na ginamit sa kahilingan.</span>
    </p>
    <div class="status-row">
      <span class="pill <?= track_h($pillClass) ?>"><span class="lbl-en">Office: <?= track_h($officeLabel) ?></span><span class="lbl-fil" lang="fil">Opisina: <?= track_h($officeLabelFil) ?></span></span>
      <?php if ($officeNote !== ""): ?><span class="muted" style="font-size:calc(13px * var(--portal-ts, 1));"><?= track_h($officeNote) ?></span><?php endif; ?>
    </div>
  </section>

  <section class="card">
    <?php if ($error !== ""): ?>
      <div class="alert alert-error bi-block" role="alert">
        <span class="lbl-en"><?= track_h($error) ?></span>
        <span class="lbl-fil" lang="fil"><?= track_h($errorFil !== "" ? $errorFil : $error) ?></span>
      </div>
    <?php endif; ?>

    <div id="saved-track-bar" class="saved-bar" hidden>
      <p class="bi-block">
        <span class="lbl-en">Reference and last name are saved on this device.</span>
        <span class="lbl-fil" lang="fil">Naka-save sa device na ito ang reference at apelyido.</span>
      </p>
      <button type="button" id="forget-track-btn" class="btn btn-secondary">
        <span class="lbl-en">Forget saved data</span><span class="lbl-fil" lang="fil">Burahin ang naka-save</span>
      </button>
    </div>

    <form method="post" action="track.php" id="track-form">
      <div class="field">
        <label for="ref"><span class="lbl-en">Reference Number</span><span class="lbl-fil" lang="fil">Reference Number</span></label>
        <input type="text" id="ref" name="ref" value="<?= track_h($refInput) ?>" placeholder="IND-YYYYMMDD-XXXXXX" maxlength="40" required autocomplete="off" autocapitalize="characters" spellcheck="false" inputmode="text">
      </div>
      <div class="field">
        <label for="last_name"><span class="lbl-en">Last Name</span><span class="lbl-fil" lang="fil">Apelyido</span></label>
        <input type="text" id="last_name" name="last_name" value="<?= track_h($surnameInput) ?>" maxlength="100" required autocomplete="family-name">
      </div>

      <label class="check-label" for="remember_device">
        <input type="checkbox" id="remember_device" name="remember_device" value="1" <?= $rememberChecked ? "checked" : "" ?>>
        <span>
          <span class="lbl-en">Remember on this device</span>
          <span class="lbl-fil" lang="fil">Tandaan sa device na ito</span>
        </span>
      </label>
      <p class="warn-text bi-block">
        <span class="lbl-en">Do not use this on a shared phone, internet cafe, or public kiosk. You can tap "Forget saved data" anytime.</span>
        <span class="lbl-fil" lang="fil">Huwag gamitin sa shared na telepono, internet cafe, o pampublikong kiosk. Maaari mong pindutin ang "Burahin ang naka-save" anumang oras.</span>
      </p>

      <button type="submit"><span class="lbl-en">Check Status</span><span class="lbl-fil" lang="fil">Tingnan ang Estado</span></button>
    </form>

    <details class="help-details">
      <summary><span class="lbl-en">Where do I find my reference number?</span><span class="lbl-fil" lang="fil">Saan makikita ang aking reference number?</span></summary>
      <ul>
        <li class="bi-block">
          <span class="lbl-en">It starts with <strong>IND-</strong> and looks like <strong>IND-YYYYMMDD-XXXXXX</strong>. It was shown after you submitted your request.</span>
          <span class="lbl-fil" lang="fil">Nagsisimula ito sa <strong>IND-</strong> at mukhang <strong>IND-YYYYMMDD-XXXXXX</strong>. Ipinakita ito pagkatapos mong magsumite ng kahilingan.</span>
        </li>
        <li class="bi-block">
          <span class="lbl-en">It is also printed on your paper claim stub or saved in your screenshot.</span>
          <span class="lbl-fil" lang="fil">Nakalimbag din ito sa iyong paper claim stub o naka-save sa screenshot.</span>
        </li>
        <li class="bi-block">
          <span class="lbl-en">Lost your reference number? Ask barangay staff for help; they can reprint your claim stub.</span>
          <span class="lbl-fil" lang="fil">Nawala ang reference number? Humingi ng tulong sa staff ng barangay; maaari nilang i-print muli ang claim stub.</span>
        </li>
      </ul>
    </details>

    <p class="privacy bi-block">
      <span class="lbl-en">For your privacy, this page shows only the document type, status, and staff remarks. It never displays your address, birthdate, or other personal details. Keep your reference number private.</span>
      <span class="lbl-fil" lang="fil">Para sa iyong privacy, ipinapakita lamang ng pahinang ito ang uri ng dokumento, estado, at paalala ng staff. Hindi nito ipinapakita ang address, kaarawan, o iba pang personal na detalye. Huwag ipakita sa iba ang reference number.</span>
    </p>
  </section>

  <?php if ($result): ?>
  <section class="card" aria-live="polite"
    id="track-result"
    data-ref="<?= track_h((string) ($result["request_number"] ?? "")) ?>"
    data-last="<?= track_h($surnameInput) ?>"
    data-posted="<?= $posted ? "1" : "0" ?>"
    data-remember="<?= $rememberChecked ? "1" : "0" ?>">
    <div class="muted" style="font-size:calc(12px * var(--portal-ts, 1)); font-weight:700; text-transform:uppercase; letter-spacing:0.05em;"><span class="lbl-en">Matching Request</span><span class="lbl-fil" lang="fil">Katugmang Kahilingan</span></div>
    <div class="ref-row" style="margin:4px 0 8px;">
      <div class="ref"><?= track_h($result["request_number"] ?? "") ?></div>
      <button type="button" class="btn btn-secondary" id="copy-track-ref"><span class="lbl-en">Copy</span><span class="lbl-fil" lang="fil">Kopyahin</span></button>
    </div>
    <p style="font-size:calc(17px * var(--portal-ts, 1)); font-weight:700; margin-bottom:4px;">
      <span class="lbl-en"><?= track_h($docPair[0]) ?></span><span class="lbl-fil" lang="fil"><?= track_h($docPair[1]) ?></span>
    </p>
    <p class="muted" style="margin-bottom:0;"><span class="lbl-en">Submitted</span><span class="lbl-fil" lang="fil">Isinumite</span> <?= track_h($result["created_at"] ?? "") ?></p>

    <?php if ($targetInfo && $targetInfo["date"] !== ""): ?>
      <div class="meta target-line<?= $targetInfo["overdue"] ? " overdue" : "" ?>">
        <span class="lbl-en">Target release: <?= track_h($targetInfo["en"]) ?> (<?= track_h($targetInfo["display"]) ?>)<?= $targetInfo["overdue"] ? " — past the target date" : "" ?></span>
        <span class="lbl-fil" lang="fil">Target na paglabas: <?= track_h($targetInfo["fil"]) ?> (<?= track_h($targetInfo["display"]) ?>)<?= $targetInfo["overdue"] ? " — lumampas na sa target na petsa" : "" ?></span>
      </div>
    <?php endif; ?>

    <div class="status-box bi-block <?= track_h($status) ?>">
      <strong><span class="lbl-en"><?= track_h($statusInfo[0]) ?></span><span class="lbl-fil" lang="fil"><?= track_h($statusInfo[2]) ?></span></strong>
      <span class="lbl-en"><?= track_h($statusInfo[1]) ?></span>
      <span class="lbl-fil" lang="fil"><?= track_h($statusInfo[3]) ?></span>
    </div>

    <?php if ($status !== "rejected" && $feeDisplay !== null && $feeDisplay["en"] !== ""
        && (array_key_exists("fee_amount", $result) || $status === "pending")): ?>
      <div class="meta bi-block fee-line" style="margin-top:10px;">
        <span class="lbl-en"><strong><?= track_h($feeDisplay["en"]) ?></strong></span>
        <span class="lbl-fil" lang="fil"><strong><?= track_h($feeDisplay["fil"]) ?></strong></span>
      </div>
    <?php endif; ?>

    <?php if ($trackOr !== ""): ?>
      <div class="meta bi-block">
        <span class="lbl-en"><strong>OR No.:</strong> <?= track_h($trackOr) ?></span>
        <span class="lbl-fil" lang="fil"><strong>Blg. ng OR:</strong> <?= track_h($trackOr) ?></span>
      </div>
    <?php endif; ?>

    <?php if ($trackReleased !== ""): ?>
      <div class="meta bi-block">
        <span class="lbl-en"><strong>Released:</strong> <?= track_h($trackReleased . ($trackReleasedBy !== "" ? " by " . $trackReleasedBy : "")) ?></span>
        <span class="lbl-fil" lang="fil"><strong>Naibigay:</strong> <?= track_h($trackReleased . ($trackReleasedBy !== "" ? " ni " . $trackReleasedBy : "")) ?></span>
      </div>
    <?php endif; ?>

    <?php if (trim((string) ($result["remarks"] ?? "")) !== ""): ?>
      <div class="remarks">
        <strong><span class="lbl-en">Remarks from staff:</span><span class="lbl-fil" lang="fil">Paalala mula sa staff:</span></strong>
        <?= track_h($result["remarks"]) ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($result["processed_at"])): ?>
      <div class="meta"><span class="lbl-en">Last updated:</span><span class="lbl-fil" lang="fil">Huling update:</span> <?= track_h($result["processed_at"]) ?></div>
    <?php endif; ?>

    <?php if ($status === "pending"): ?>
      <p class="meta bi-block">
        <span class="lbl-en">Please check again later. The average review time depends on the barangay office's schedule.</span>
        <span class="lbl-fil" lang="fil">Pakitingnan muli mamaya. Depende sa iskedyul ng opisina ng barangay ang tagal ng pagsusuri.</span>
      </p>
    <?php elseif ($status === "approved"): ?>
      <p class="meta bi-block">
        <span class="lbl-en">Bring a valid ID and your reference number or claim stub when claiming. Check the office availability note above before visiting.</span>
        <span class="lbl-fil" lang="fil">Magdala ng valid ID at reference number o claim stub kapag kukunin ang dokumento. Tingnan ang estado ng opisina sa itaas bago bumisita.</span>
      </p>
    <?php else: ?>
      <p class="meta bi-block">
        <span class="lbl-en">You may visit or call the barangay office if you need help understanding this decision.</span>
        <span class="lbl-fil" lang="fil">Maaari kang bumisita o tumawag sa opisina ng barangay kung kailangan mo ng tulong sa pag-unawa sa desisyong ito.</span>
      </p>
    <?php endif; ?>

    <?php if ($surveyUrl !== "" && preg_match('#^https://#i', $surveyUrl)): ?>
      <p style="margin:14px 0 0;">
        <a class="btn btn-secondary" href="<?= track_h($surveyUrl) ?>" target="_blank" rel="noopener">
          <span class="lbl-en">Help us improve: short survey</span><span class="lbl-fil" lang="fil">Tumulong sa pagpapabuti: maikling survey</span>
        </a>
      </p>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <section class="card help-card">
    <h2><span class="lbl-en">Need help?</span><span class="lbl-fil" lang="fil">Kailangan ng tulong?</span></h2>
    <ul>
      <li class="bi-block">
        <span class="lbl-en">Ask a family member or barangay staff to help you check your request.</span>
        <span class="lbl-fil" lang="fil">Humingi ng tulong sa pamilya o staff ng barangay sa pagtingin ng iyong kahilingan.</span>
      </li>
      <li class="bi-block">
        <span class="lbl-en">No smartphone or internet? Ask barangay staff to print a paper claim stub for you.</span>
        <span class="lbl-fil" lang="fil">Walang smartphone o internet? Hilingin sa staff ng barangay na i-print ang paper claim stub para sa iyo.</span>
      </li>
      <li class="bi-block">
        <span class="lbl-en">When claiming, bring a valid ID and your claim stub or reference number.</span>
        <span class="lbl-fil" lang="fil">Kapag kukunin ang dokumento, magdala ng valid ID at claim stub o reference number.</span>
      </li>
    </ul>
  </section>
</div>

<script src="assets/portal.js?v=20261225"></script>
<script>
(function () {
  "use strict";
  const TRACK_KEY = "bdrs_saved_track";
  const form = document.getElementById("track-form");
  const refEl = document.getElementById("ref");
  const lastEl = document.getElementById("last_name");
  const rememberEl = document.getElementById("remember_device");
  const savedBar = document.getElementById("saved-track-bar");
  const forgetBtn = document.getElementById("forget-track-btn");
  const resultEl = document.getElementById("track-result");

  function storage() {
    return window.PortalUI ? PortalUI.storage : { get: () => null, set: () => {}, remove: () => {} };
  }
  function readSaved() {
    try {
      const raw = storage().get(TRACK_KEY);
      if (!raw) { return null; }
      const data = JSON.parse(raw);
      if (!data || typeof data.ref !== "string" || typeof data.last !== "string") { return null; }
      return data;
    } catch (_e) { return null; }
  }
  function refreshSavedBar(show) {
    const saved = readSaved();
    savedBar.hidden = !(show || saved);
  }
  function normalizeRef(value) {
    return String(value || "").toUpperCase().replace(/\s+/g, "");
  }

  refEl.addEventListener("input", function () {
    const start = refEl.selectionStart;
    refEl.value = normalizeRef(refEl.value);
    try { refEl.setSelectionRange(start, start); } catch (_e) {}
  });

  if (resultEl) {
    const ref = resultEl.getAttribute("data-ref") || "";
    const last = resultEl.getAttribute("data-last") || "";
    const posted = resultEl.getAttribute("data-posted") === "1";
    const remembered = resultEl.getAttribute("data-remember") === "1";
    if (posted && remembered) {
      storage().set(TRACK_KEY, JSON.stringify({ ref: ref, last: last }));
      refreshSavedBar(true);
    } else if (posted && !remembered) {
      storage().remove(TRACK_KEY);
      refreshSavedBar(false);
    }
  }

  if (form) {
    const saved = readSaved();
    const posted = <?= $posted ? "true" : "false" ?>;
    if (saved && !posted) {
      if (!refEl.value.trim()) { refEl.value = saved.ref; }
      if (normalizeRef(refEl.value) === normalizeRef(saved.ref) && !lastEl.value.trim()) {
        lastEl.value = saved.last;
      }
      if (normalizeRef(refEl.value) === normalizeRef(saved.ref)) {
        rememberEl.checked = true;
      }
      refreshSavedBar(true);
    } else {
      refreshSavedBar(false);
    }
    form.addEventListener("submit", function () {
      if (!rememberEl.checked) {
        storage().remove(TRACK_KEY);
      }
    });
  }

  if (forgetBtn) {
    forgetBtn.addEventListener("click", function () {
      storage().remove(TRACK_KEY);
      rememberEl.checked = false;
      refreshSavedBar(false);
    });
  }

  const copyBtn = document.getElementById("copy-track-ref");
  if (copyBtn && resultEl) {
    copyBtn.addEventListener("click", async function () {
      const ref = resultEl.getAttribute("data-ref") || "";
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(ref);
        } else {
          const ta = document.createElement("textarea");
          ta.value = ref;
          ta.setAttribute("readonly", "");
          ta.style.position = "fixed";
          ta.style.opacity = "0";
          document.body.appendChild(ta);
          ta.select();
          document.execCommand("copy");
          ta.remove();
        }
        copyBtn.textContent = (window.PortalUI && PortalUI.getLang() === "fil") ? "Nakopya!" : ((window.PortalUI && PortalUI.getLang() === "bilingual") ? "Copied! / Nakopya!" : "Copied!");
        setTimeout(() => {
          const l = window.PortalUI ? PortalUI.getLang() : "bilingual";
          copyBtn.innerHTML = l === "fil" ? '<span class="lbl-fil" lang="fil">Kopyahin</span>' : (l === "en" ? '<span class="lbl-en">Copy</span>' : '<span class="lbl-en">Copy</span><span class="lbl-fil" lang="fil">Kopyahin</span>');
          if (window.PortalUI) { PortalUI.apply(); }
        }, 1800);
      } catch (_e) {
        copyBtn.textContent = "Select and copy above / Piliin at kopyahin sa itaas";
      }
    });
  }
})();
</script>
</body>
</html>
