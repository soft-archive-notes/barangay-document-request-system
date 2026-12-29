<?php
date_default_timezone_set("Asia/Manila");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/config/ratelimit.php";
require_once __DIR__ . "/config/office.php";
require_once __DIR__ . "/config/schema.php";
require_once __DIR__ . "/config/document.php";

function track_h(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
}

$refInput = strtoupper(trim((string) ($_GET["ref"] ?? "")));
$refInput = mb_substr($refInput, 0, 40);
$surnameInput = "";
$error = "";
$result = null;
$invalidRef = false;
$invalidSurname = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $refInput = strtoupper(trim((string) ($_POST["ref"] ?? "")));
    $surnameInput = trim((string) ($_POST["last_name"] ?? ""));

    if (rl_too_many($pdo, "track_ip", rl_ip(), 10, 600)) {
        $error = "Too many tracking attempts. Please wait a few minutes and try again.";
    } else {
        rl_hit($pdo, "track_ip", rl_ip());
        if (!preg_match('/^CLR-\d{8}-[A-Z0-9]{6}$/', $refInput)
            || $surnameInput === ""
            || mb_strlen($surnameInput) > 100) {
            $error = "Please enter a valid reference number and the last name used in the request.";
            $invalidRef = !preg_match('/^CLR-\d{8}-[A-Z0-9]{6}$/', $refInput);
            $invalidSurname = $surnameInput === "" || mb_strlen($surnameInput) > 100;
        } else {
            try {
                $columns = db_table_columns($pdo, "requests");
                $fields = ["request_number", "last_name", "document_type", "status", "created_at"];
                foreach (["remarks", "processed_at"] as $col) {
                    if (in_array($col, $columns, true)) {
                        $fields[] = $col;
                    }
                }
                $sql = "SELECT " . implode(", ", $fields) . " FROM requests
                        WHERE request_number = ? AND LOWER(last_name) = LOWER(?) AND document_type = ? LIMIT 1";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$refInput, $surnameInput, clearance_document_type()]);
                $row = $stmt->fetch();
                if ($row) {
                    $result = $row;
                } else {
                    $error = "No matching request found. Check your reference number and last name.";
                }
            } catch (Throwable $e) {
                error_log("Tracking lookup failed: " . $e->getMessage());
                $error = "We could not check that request right now. Please try again later.";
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
$pillClass = $officeStatus === "closed" ? "pill-closed" : ($officeStatus === "limited" ? "pill-limited" : "pill-open");

$statusCopy = [
    "pending" => ["Under review", "Your request is waiting for staff review."],
    "approved" => ["Approved", "Your request has been approved. Please follow any remarks below for claiming."],
    "rejected" => ["Not approved", "Your request was not approved. Please contact the barangay office for details."],
];
$status = $result ? strtolower((string) ($result["status"] ?? "pending")) : "";
$statusInfo = $statusCopy[$status] ?? $statusCopy["pending"];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Track a Barangay Clearance Request — Barangay Service Portal</title>
<link rel="stylesheet" href="assets/accessibility.css">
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
  .topbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 18px; flex-wrap: wrap; }
  .brand-tag { font-size: 11.5px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #b45309; }
  .nav-link { font-size: 13.5px; font-weight: 600; color: var(--muted); text-decoration: none; padding: 8px 14px; border-radius: 999px; background: var(--surface); border: 1px solid var(--border); }
  .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 22px; box-shadow: var(--shadow); margin-bottom: 16px; }
  h1 { margin: 4px 0 8px; font-size: clamp(25px, 6vw, 32px); line-height: 1.15; color: var(--accent); }
  h2 { margin: 0 0 8px; font-size: 20px; color: var(--accent); }
  p { margin: 0 0 12px; }
  .muted { color: var(--muted); font-size: 14.5px; }
  label { display: block; font-size: 13.5px; font-weight: 600; margin-bottom: 6px; }
  .field { margin-bottom: 14px; }
  input { width: 100%; border: 1px solid #d5dce7; border-radius: 10px; padding: 11px 13px; font-size: 15px; font-family: inherit; color: var(--text); }
  input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(19, 41, 75, 0.1); }
  button, .btn { display: inline-flex; justify-content: center; align-items: center; border: 0; border-radius: 10px; font-size: 15px; font-weight: 600; padding: 12px 18px; cursor: pointer; text-decoration: none; background: var(--accent); color: #fff; }
  button { width: 100%; }
  .alert { border-radius: 10px; padding: 12px 14px; margin-bottom: 14px; font-size: 14px; font-weight: 600; }
  .alert-error { background: var(--closed-bg); color: var(--closed-fg); }
  .pill { display: inline-flex; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 700; letter-spacing: 0.03em; text-transform: uppercase; }
  .pill-open { background: var(--open-bg); color: var(--open-fg); }
  .pill-limited { background: var(--limited-bg); color: var(--limited-fg); }
  .pill-closed { background: var(--closed-bg); color: var(--closed-fg); }
  .status-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 6px; }
  .ref { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; font-size: 16px; color: var(--accent); overflow-wrap: anywhere; }
  .status-box { border-radius: 12px; padding: 14px; margin-top: 12px; border: 1px solid var(--border); background: var(--subtle); }
  .status-box.approved { background: var(--open-bg); color: var(--open-fg); border-color: #b7e0c4; }
  .status-box.rejected { background: var(--closed-bg); color: var(--closed-fg); border-color: #fecaca; }
  .status-box.pending { background: var(--limited-bg); color: var(--limited-fg); border-color: #f2d18b; }
  .status-box strong { display: block; font-size: 18px; margin-bottom: 3px; }
  .remarks { margin-top: 12px; padding: 11px 13px; border-radius: 10px; background: var(--surface); border: 1px solid var(--border); color: var(--text); font-size: 14.5px; overflow-wrap: anywhere; }
  .meta { font-size: 13px; color: var(--muted); margin-top: 10px; }
  .privacy { font-size: 12.5px; color: var(--muted); margin-top: 12px; }
  .capstone-notice { margin: 0 0 14px; padding: 12px 14px; border-radius: 10px; background: var(--limited-bg); color: var(--limited-fg); border: 1px solid #f2d18b; font-size: 14px; font-weight: 600; text-align: center; }
  .capstone-notice span { display: block; }
  .capstone-notice .fil { margin-top: 4px; font-weight: 500; }
</style>
</head>
<body>
<div class="container">
  <a class="skip-link" href="#main-content">Skip to main content</a>
  <div class="accessibility-bar" data-accessibility-controls role="group" aria-label="Accessibility preferences">
    <span>Text size <span data-text-size-value aria-live="polite">100%</span></span>
    <button type="button" data-scale="-1" aria-label="Decrease text size">A-</button>
    <button type="button" data-scale="1" aria-label="Increase text size">A+</button>
  </div>
  <header class="topbar">
    <span class="brand-tag">Barangay Service Portal</span>
    <span style="display:flex; gap:8px; flex-wrap:wrap;">
      <a class="nav-link" href="index.html">Request Form</a>
      <a class="nav-link" href="staff/login.php">Staff Portal</a>
    </span>
  </header>

  <main id="main-content" tabindex="-1">
  <div class="capstone-notice" role="note">
    <span><strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data. Do not enter real personal information.</span>
    <span class="fil" lang="fil"><strong>Proyekto ng estudyante.</strong> Hindi ito opisyal na website ng gobyerno. Demo lamang: gumamit ng sample data. Huwag maglagay ng tunay na personal na impormasyon.</span>
  </div>

  <section class="card">
    <h1>Track a Request</h1>
    <p class="muted">Enter the reference number from your claim stub and the last name you used in the request.</p>
    <div class="status-row">
      <span class="pill <?= track_h($pillClass) ?>">Office: <?= track_h($officeLabel) ?></span>
      <?php if ($officeNote !== ""): ?><span class="muted" style="font-size:13px;"><?= track_h($officeNote) ?></span><?php endif; ?>
    </div>
  </section>

  <section class="card">
    <?php if ($error !== ""): ?><div class="alert alert-error" id="track-error" role="alert"><?= track_h($error) ?></div><?php endif; ?>
    <form method="post" action="track.php">
      <div class="field">
        <label for="ref">Reference Number</label>
        <input type="text" id="ref" name="ref" value="<?= track_h($refInput) ?>" placeholder="CLR-20261220-AB12CD" maxlength="40" required autocomplete="off" autocapitalize="characters" spellcheck="false" <?= $invalidRef ? 'aria-invalid="true" aria-describedby="track-error"' : '' ?>>
      </div>
      <div class="field">
        <label for="last_name">Last Name</label>
        <input type="text" id="last_name" name="last_name" value="<?= track_h($surnameInput) ?>" maxlength="100" required autocomplete="family-name" <?= $invalidSurname ? 'aria-invalid="true" aria-describedby="track-error"' : '' ?>>
      </div>
      <button type="submit">Check Status</button>
    </form>
    <p class="privacy">For your privacy, this page shows only the document type, status, and staff remarks. It never displays your address, birthdate, or other personal details. Keep your reference number private.</p>
  </section>

  <?php if ($result): ?>
  <section class="card" aria-live="polite">
    <div class="muted" style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.05em;">Matching Request</div>
    <div class="ref" style="margin:4px 0 8px;"><?= track_h($result["request_number"] ?? "") ?></div>
    <p style="font-size:17px; font-weight:700; margin-bottom:4px;"><?= track_h(clearance_title()) ?></p>
    <p class="muted" style="margin-bottom:0;">Submitted <?= track_h($result["created_at"] ?? "") ?></p>

    <div class="status-box <?= track_h($status) ?>">
      <strong><?= track_h($statusInfo[0]) ?></strong>
      <?= track_h($statusInfo[1]) ?>
    </div>

    <?php if (trim((string) ($result["remarks"] ?? "")) !== ""): ?>
      <div class="remarks"><strong>Remarks from staff:</strong> <?= track_h($result["remarks"]) ?></div>
    <?php endif; ?>

    <?php if (!empty($result["processed_at"])): ?>
      <div class="meta">Last updated: <?= track_h($result["processed_at"]) ?></div>
    <?php endif; ?>

    <?php if ($status === "pending"): ?>
      <p class="meta">Please check again later. The average review time depends on the barangay office's schedule.</p>
    <?php elseif ($status === "approved"): ?>
      <p class="meta">Bring a valid ID and your reference number when claiming. Check the office availability note above before visiting.</p>
    <?php else: ?>
      <p class="meta">You may visit or call the barangay office if you need help understanding this decision.</p>
    <?php endif; ?>
  </section>
  <?php endif; ?>
  </main>
</div>
<script src="assets/accessibility.js" defer></script>
</body>
</html>
