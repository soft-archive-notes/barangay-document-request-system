<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";

enforce_session_timeout($pdo);

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}
if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Admins only.");
}

$error = "";
$errors = [];
$settings = get_settings($pdo);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    [$clean, $errors] = settings_validate_input($_POST);
    if ($errors) {
        $error = implode(" ", $errors);
    } else {
        try {
            save_settings($pdo, $clean, (string) ($_SESSION["username"] ?? "admin"));
            log_action($pdo, "updated barangay settings");
            header("Location: settings.php?saved=1");
            exit;
        } catch (Throwable $e) {
            error_log("Settings save failed: " . $e->getMessage());
            $error = "Could not save the settings right now. Please try again.";
        }
    }
}

page_top("Barangay Settings");
?>
<style>
  .settings-ok {
    margin: 0 0 14px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #e7f6ec;
    color: #156936;
    border: 1px solid #b7e0c4;
    font-size: 0.88rem;
  }
  textarea {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--card);
    color: var(--ink);
    font-family: inherit;
    font-size: 0.95rem;
    line-height: 1.45;
    resize: vertical;
  }
  textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(20, 50, 99, 0.1); }
  .hint-text { display: block; margin-top: 5px; font-size: 0.78rem; color: var(--label); }
  .check-card {
    margin-top: 10px;
    padding: 12px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--surface-soft);
  }
  .check-card label { display: flex; align-items: flex-start; gap: 8px; font-size: 0.88rem; cursor: pointer; margin-bottom: 8px; }
  .check-card input[type="checkbox"] { width: auto; margin-top: 2px; }
  .warn-text { color: #8a5300; font-size: 0.84rem; }
  .coming-pill {
    display: inline-block;
    margin-left: 6px;
    padding: 2px 8px;
    border-radius: 999px;
    background: #fff6e0;
    border: 1px solid #f0d29a;
    color: #7a4b00;
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    vertical-align: middle;
  }
  .placeholder-card {
    border-style: dashed;
    background: #fafbfc;
  }
  .placeholder-card p { margin: 0 0 8px; font-size: 0.9rem; }
  .placeholder-card p:last-child { margin-bottom: 0; }
</style>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_GET["saved"]) && $_GET["saved"] === "1" && $error === ""): ?>
  <p class="settings-ok">Barangay settings saved. New Barangay Clearances will use these details.</p>
<?php endif; ?>

<div style="margin-bottom:14px; display:flex; gap:10px; flex-wrap:wrap;">
  <a class="nav-btn" href="admin.php">&larr; Back to admin</a>
  <a class="nav-btn" href="dashboard.php">Requests</a>
</div>

<section class="group-card">
  <h2 class="group-title">Barangay Details</h2>
  <form method="post">
    <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
    <div class="grid-2">
      <label>
        <span class="field-label">Barangay name</span>
        <input name="barangay_name" maxlength="120" required value="<?= h($settings["barangay_name"] ?? "") ?>">
      </label>
      <label>
        <span class="field-label">City</span>
        <input name="city" maxlength="100" required value="<?= h($settings["city"] ?? "") ?>">
      </label>
    </div>
    <label style="margin-top:14px;">
      <span class="field-label">Address line</span>
      <input name="address_line" maxlength="200" required value="<?= h($settings["address_line"] ?? "") ?>">
    </label>
    <label style="margin-top:14px;">
      <span class="field-label">Contact numbers</span>
      <input name="contact_numbers" maxlength="150" value="<?= h($settings["contact_numbers"] ?? "") ?>">
    </label>
    <label style="margin-top:14px;">
      <span class="field-label">Motto / tagline</span>
      <input name="motto" maxlength="80" value="<?= h($settings["motto"] ?? "") ?>">
    </label>
    <label style="margin-top:14px;">
      <span class="field-label">Official site URL for certificate QR / Opisyal na URL para sa QR ng sertipiko</span>
      <input type="url" name="app_base_url" maxlength="200" value="<?= h($settings["app_base_url"] ?? "") ?>" placeholder="https://your-site.example">
      <span class="hint-text">Use the final HTTPS address. Leave blank only for local testing. The QR signing key is stored privately and is never shown here. / Gamitin ang pinal na HTTPS address. Iwanang blangko para lamang sa lokal na pagsusuri. Nakatago at hindi ipinapakita rito ang susi ng QR.</span>
    </label>

    <h2 class="group-title" style="margin-top:22px;">Officials</h2>
    <div class="grid-2">
      <label>
        <span class="field-label">Punong Barangay</span>
        <input name="captain_name" maxlength="100" required value="<?= h($settings["captain_name"] ?? "") ?>">
      </label>
      <label>
        <span class="field-label">SK Chairman</span>
        <input name="sk_chair_name" maxlength="100" value="<?= h($settings["sk_chair_name"] ?? "") ?>">
      </label>
      <label>
        <span class="field-label">Barangay Secretary</span>
        <input name="secretary_name" maxlength="100" value="<?= h($settings["secretary_name"] ?? "") ?>">
      </label>
      <label>
        <span class="field-label">Barangay Treasurer</span>
        <input name="treasurer_name" maxlength="100" value="<?= h($settings["treasurer_name"] ?? "") ?>">
      </label>
    </div>
    <label style="margin-top:14px;">
      <span class="field-label">Sangguniang Barangay Members</span>
      <textarea name="council_members" rows="8" maxlength="2000"><?= h($settings["council_members"] ?? "") ?></textarea>
      <span class="hint-text">One name per line (up to 20). The certificate adds "HON." before each name, so enter names without that prefix.</span>
    </label>

    <h2 class="group-title" style="margin-top:22px;">Certificate QR Verification / Beripikasyon ng QR ng Sertipiko</h2>
    <div class="check-card placeholder-card">
      <p><strong>Approved Barangay Clearances receive a signed QR code and fingerprint.</strong> The public verification page shows only a masked name and certificate status. / <strong>May nilagdaang QR code at fingerprint ang mga aprubadong Barangay Clearance.</strong> Nakubliang pangalan at katayuan lamang ang makikita sa pampublikong pahina.</p>
      <p class="hint-text" style="margin-top:0;">The QR signing key is generated and kept server-side. It is not shown in this page or accepted from form submissions. Signature image upload remains unavailable. / Awtomatikong ginagawa at itinatago sa server ang susi ng QR. Hindi ito ipinapakita o tinatanggap mula sa form. Hindi pa magagamit ang pag-upload ng larawan ng pirma.</p>
    </div>

    <h2 class="group-title" style="margin-top:22px;">Certificate Watermark</h2>
    <div class="check-card">
      <label>
        <input type="checkbox" name="watermark_enabled" value="1" <?= (($settings["watermark_enabled"] ?? "1") === "1") ? "checked" : "" ?>>
        <span>Show the <strong>SAMPLE - NOT VALID</strong> watermark on Barangay Clearances. Keep this checked while the system is used for demonstration or testing.</span>
      </label>
      <label>
        <input type="checkbox" name="confirm_watermark" value="1">
        <span class="warn-text">If you unchecked the watermark above, I confirm that the barangay has officially authorized live certificate use.</span>
      </label>
    </div>

    <p class="hint-text" style="margin-top:12px;">The certificate images <code>staff/seal.png</code> and <code>staff/bagong.png</code> are files on the server. Replace them through File Manager or the deploy process; they are not edited here.</p>

    <div class="actions-row">
      <button type="submit">Save settings</button>
    </div>
  </form>
</section>
<?php
page_bottom();
