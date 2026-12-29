<?php
// Placeholder page for future QR certificate verification.
// Kept public and static for now so it needs no database columns or migration.
date_default_timezone_set("Asia/Manila");

header("Content-Type: text/html; charset=UTF-8");
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("X-Robots-Tag: noindex, nofollow");
header("Referrer-Policy: no-referrer");
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Certificate Verification Coming Soon</title>
<link rel="stylesheet" href="assets/accessibility.css">
<style>
  :root {
    --bg: #f3f6f2; --surface: #ffffff; --ink: #17211a; --muted: #5c6b60;
    --line: #dbe4dc; --accent: #14532d; --warn-bg: #fff7e6; --warn-line: #f0d29a;
    --warn-ink: #7a4b00; --radius: 16px; --shadow: 0 10px 30px rgba(20, 50, 30, 0.07);
  }
  * { box-sizing: border-box; }
  body {
    margin: 0; padding: 28px 16px 56px; background: var(--bg); color: var(--ink);
    font: 15px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
  }
  .wrap { max-width: 620px; margin: 0 auto; }
  .top { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
  .brand { font-size: 11.5px; font-weight: 800; letter-spacing: 0.09em; text-transform: uppercase; color: #8a6412; }
  .card { background: var(--surface); border: 1px solid var(--line); border-top: 5px solid #b45309; border-radius: var(--radius); padding: 26px; box-shadow: var(--shadow); }
  .pill { display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 999px; font-size: 11.5px; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; background: var(--warn-bg); color: var(--warn-ink); border: 1px solid var(--warn-line); }
  h1 { margin: 12px 0 8px; font-size: clamp(24px, 5vw, 32px); line-height: 1.15; color: var(--accent); }
  p { margin: 0 0 12px; color: var(--muted); }
  .note { padding: 12px 14px; border-radius: 12px; background: var(--warn-bg); border: 1px solid var(--warn-line); color: var(--warn-ink); font-size: 14px; font-weight: 600; }
  .foot { text-align: center; font-size: 12px; color: var(--muted); margin-top: 18px; }
  .capstone-notice { margin: 0 0 14px; padding: 12px 14px; border-radius: 12px; background: var(--warn-bg); color: var(--warn-ink); border: 1px solid var(--warn-line); font-size: 14px; font-weight: 600; text-align: center; }
  .capstone-notice span { display: block; }
  .capstone-notice .fil { margin-top: 4px; font-weight: 500; }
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
  <div class="top">
    <div class="brand">Certificate Verification &mdash; Student Demo</div>
    <a href="index.html" style="font-size:13px; color:var(--muted);">Back to home</a>
  </div>

  <main id="main-content" tabindex="-1">
  <div class="capstone-notice" role="note">
    <span><strong>Student capstone project.</strong> Not an official government website. Demo only: use sample data. Do not enter real personal information.</span>
    <span class="fil" lang="fil"><strong>Proyekto ng estudyante.</strong> Hindi ito opisyal na website ng gobyerno. Demo lamang: gumamit ng sample data. Huwag maglagay ng tunay na personal na impormasyon.</span>
  </div>

  <section class="card">
    <span class="pill">Coming soon</span>
    <h1>Certificate verification is not available yet.</h1>
    <p class="note">Online QR certificate verification is planned for a future update.</p>
    <p>Barangay Clearances printed today do not include a verification QR code. To confirm a clearance, please contact the Barangay office directly.</p>
    <p>This placeholder page does not look up or display any personal information.</p>
  </section>
  </main>

  <div class="foot">Barangay Clearance Request System — Student Capstone Project (Demo)</div>
</div>
<script src="assets/accessibility.js" defer></script>
</body>
</html>
