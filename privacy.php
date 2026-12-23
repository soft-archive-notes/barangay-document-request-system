<?php
// Privacy notice for the Barangay Document Request System (student capstone project).
date_default_timezone_set("Asia/Manila");
$noticeVersion = "1.0";
$noticeEffective = "";
$barangayName = "Barangay";
try {
    require_once __DIR__ . "/config/database.php";
    require_once __DIR__ . "/config/settings.php";
    $pnSettings = get_settings($pdo);
    $noticeVersion = trim((string) ($pnSettings["privacy_notice_version"] ?? "")) ?: "1.0";
    $noticeEffective = trim((string) ($pnSettings["privacy_notice_effective"] ?? ""));
    $barangayName = trim((string) ($pnSettings["barangay_name"] ?? "")) ?: "Barangay";
} catch (Throwable $e) {
    error_log("Privacy notice settings failed: " . $e->getMessage());
}
function pn_h(?string $s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Privacy Notice — Barangay Document Request</title>
<style>
  :root { --bg: #f5f7fa; --surface: #ffffff; --text: #111827; --muted: #5b6475; --border: #e5e9f0; --accent: #13294b; --radius: 12px; --shadow: 0 8px 28px rgba(17, 24, 39, 0.05); }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, Helvetica, Arial, sans-serif; background: var(--bg); color: var(--text); line-height: 1.6; }
  .container { max-width: 720px; margin: 0 auto; padding: 24px 18px 64px; }
  .card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 24px; box-shadow: var(--shadow); margin-bottom: 18px; }
  h1 { margin: 0 0 10px; font-size: 24px; font-weight: 750; }
  h2 { margin: 18px 0 8px; font-size: 18px; font-weight: 700; color: var(--accent); }
  p { margin: 0 0 12px; color: var(--text); }
  ul { margin: 0 0 12px; padding-left: 20px; }
  li { margin-bottom: 6px; color: var(--text); }
  .placeholder { color: #b45309; font-weight: 600; }
  .back { display: inline-block; margin-bottom: 16px; font-size: 14px; font-weight: 600; color: var(--accent); text-decoration: none; }
  .back:hover { text-decoration: underline; }
  .small { font-size: 13px; color: var(--muted); }
  .version { font-size: 12px; color: var(--muted); margin-top: 6px; }
  .capstone-notice { margin: 0 0 16px; padding: 12px 14px; border-radius: 8px; background: #fff6e0; color: #8a5300; border: 1px solid #f2d18b; font-size: 14px; font-weight: 600; text-align: center; }
</style>
</head>
<body>
<div class="container">
  <a class="back" href="index.html">&larr; Back to request form</a>

  <div class="capstone-notice">
    <strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data. Do not enter real personal information.
  </div>

  <section class="card">
    <h1>Privacy Notice</h1>
    <p class="version">Version: <?= pn_h($noticeVersion) ?><?= $noticeEffective !== "" ? " &middot; Effective: " . pn_h($noticeEffective) : "" ?> &middot; Data Privacy Act of 2012 (Republic Act No. 10173)</p>

    <h2>1. Who we are</h2>
    <p>This portal is a student capstone project for a barangay document request system. It is not an official government website. Demo only: use sample data. Do not enter real personal information.</p>

    <h2>2. Data we collect</h2>
    <p>When you submit a request, we collect the personal data you provide in the form, including:</p>
    <ul>
      <li>Full name (first, middle, last)</li>
      <li>Sex</li>
      <li>Birthdate</li>
      <li>Purok / street address</li>
      <li>Document type and purpose</li>
      <li>Additional details you optionally provide</li>
    </ul>
    <p class="small">We do not collect sensitive personal information (e.g., health, genetic, or biometric data) unless you voluntarily include it in the Additional Details field.</p>

    <h2>3. Purpose of collection</h2>
    <p>We collect your data to:</p>
    <ul>
      <li>Process and evaluate your barangay document request</li>
      <li>Issue a reference number and certificate (if approved)</li>
      <li>Allow you to track your request status</li>
      <li>Enable staff to review, approve, or reject your request</li>
    </ul>

    <h2>4. Who can see your data</h2>
    <p>Your data is accessible only to authorized staff who process requests and system administrators maintaining the portal. We do not sell or share your personal data with third parties, except as required by law.</p>

    <h2>5. Where your data is stored</h2>
    <p>Your data is stored in the project's database on the hosting server used for this capstone demo. Access is restricted to authorized personnel with individual accounts.</p>

    <h2>6. How long we keep your data</h2>
    <p>We retain your request records until the capstone defense, after which they are deleted. The barangay keeps request records only as long as needed to process and release the document and to meet its records-retention schedule.</p>

    <h2>7. Your rights under the Data Privacy Act</h2>
    <p>You have the right to:</p>
    <ul>
      <li><strong>Access</strong> — request a copy of the personal data we hold about you</li>
      <li><strong>Correction</strong> — ask us to correct inaccurate or incomplete data</li>
      <li><strong>Erasure / blocking</strong> — request removal or blocking of your data where the law allows</li>
      <li><strong>Objection</strong> — object to processing of your data for certain purposes</li>
      <li><strong>Complaint</strong> — file a complaint with the National Privacy Commission (NPC) if you believe your rights have been violated</li>
    </ul>

    <h2>8. How to exercise your rights or contact us</h2>
    <p>To exercise any of the above rights, or for questions about this notice, contact:</p>
    <p>
      Capstone Project Team<br>
      Email: coding1234.e@gmail.com
    </p>
    <p class="small">National Privacy Commission: https://www.privacy.gov.ph</p>

    <h2>9. Changes to this notice</h2>
    <p>We may update this privacy notice from time to time. The current version is shown at the top of this page. Continued use of the portal after changes means you accept the updated notice.</p>
  </section>
</div>
</body>
</html>
