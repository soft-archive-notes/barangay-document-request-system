<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/processing.php";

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
    $existingKey = verification_hmac_key($settings);
    if (trim((string) ($clean["verification_hmac_key"] ?? "")) === "") {
        $clean["verification_hmac_key"] = $existingKey !== "" ? $existingKey : bin2hex(random_bytes(32));
    }
    $oldSignature = verification_signature_file_valid((string) ($settings["captain_signature_file"] ?? ""));
    $clean["captain_signature_file"] = $oldSignature;
    $newSignature = "";
    $staleSignature = "";
    $uploadError = "";

    if (!$errors) {
        if (!empty($_POST["remove_signature"])) {
            $clean["captain_signature_file"] = "";
        } elseif (isset($_FILES["captain_signature"])
            && is_array($_FILES["captain_signature"])
            && (int) ($_FILES["captain_signature"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES["captain_signature"];
            $uploadErr = (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE);
            $size = (int) ($file["size"] ?? 0);
            $tmp = (string) ($file["tmp_name"] ?? "");
            if ($uploadErr !== UPLOAD_ERR_OK) {
                $uploadError = in_array($uploadErr, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? "The signature image is too large. Use an image up to 512 KB."
                    : "The signature image could not be uploaded. Please try again.";
            } elseif ($size <= 0 || $size > 512 * 1024) {
                $uploadError = "The signature image must be 512 KB or smaller.";
            } elseif ($tmp === "" || !is_uploaded_file($tmp)) {
                $uploadError = "The signature image could not be uploaded. Please try again.";
            } else {
                $mime = "";
                if (function_exists("finfo_open")) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $mime = (string) finfo_file($finfo, $tmp);
                    }
                }
                $allowed = ["image/png" => "png", "image/jpeg" => "jpg", "image/webp" => "webp"];
                $dimensions = @getimagesize($tmp);
                $ext = $allowed[$mime] ?? "";
                if ($ext === "" || !$dimensions || empty($dimensions["mime"]) || ($allowed[$dimensions["mime"]] ?? "") !== $ext) {
                    $uploadError = "The signature must be a valid PNG, JPG, or WebP image.";
                } elseif ((int) $dimensions[0] < 10 || (int) $dimensions[1] < 10
                    || (int) $dimensions[0] > 3000 || (int) $dimensions[1] > 3000) {
                    $uploadError = "The signature image dimensions must be between 10 and 3000 pixels.";
                } else {
                    $dir = verification_signatures_dir();
                    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                        $uploadError = "The signature folder could not be created on the server.";
                    } else {
                        $guard = $dir . "/.htaccess";
                        if (!file_exists($guard)) {
                            @file_put_contents($guard, "<FilesMatch \"(?i)\\.(php|phtml|phar|pl|py|cgi|sh|htaccess)$\">\n  <IfModule mod_authz_core.c>\n    Require all denied\n  </IfModule>\n  <IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n  </IfModule>\n</FilesMatch>\n");
                        }
                        $name = "captain-" . bin2hex(random_bytes(8)) . "." . $ext;
                        if (!move_uploaded_file($tmp, $dir . "/" . $name)) {
                            $uploadError = "The signature image could not be saved. Please try again.";
                        } else {
                            $newSignature = $name;
                            $clean["captain_signature_file"] = $name;
                        }
                    }
                }
            }
        }
    }

    if ($oldSignature !== "" && $oldSignature !== (string) $clean["captain_signature_file"]) {
        $staleSignature = $oldSignature;
    }
    $settings = $clean;
    if ($errors) {
        $error = implode(" ", $errors);
    } elseif ($uploadError !== "") {
        $error = $uploadError;
    } else {
        try {
            save_settings($pdo, $clean, (string) ($_SESSION["username"] ?? "admin"));
            if ($staleSignature !== "" && !verification_signature_in_use($pdo, $staleSignature)) {
                @unlink(verification_signatures_dir() . "/" . $staleSignature);
            }
            log_action($pdo, "updated barangay settings");
            header("Location: settings.php?saved=1");
            exit;
        } catch (Throwable $e) {
            if ($newSignature !== "") {
                @unlink(verification_signatures_dir() . "/" . $newSignature);
            }
            error_log("Settings save failed: " . $e->getMessage());
            $error = "Could not save the settings right now. Please try again.";
        }
    }
}

$signatureUrl = verification_signature_url($settings);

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
</style>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
<?php if (isset($_GET["saved"]) && $_GET["saved"] === "1" && $error === ""): ?>
  <p class="settings-ok">Barangay settings saved. New certificates will use these details.</p>
<?php endif; ?>

<div style="margin-bottom:14px; display:flex; gap:10px; flex-wrap:wrap;">
  <a class="nav-btn" href="admin.php">&larr; Back to admin</a>
  <a class="nav-btn" href="dashboard.php">Requests</a>
  <a class="nav-btn" href="profile.php">Profile &amp; Branding</a>
  <a class="nav-btn" href="backup.php">Backup &amp; Continuity</a>
</div>

<section class="group-card">
  <h2 class="group-title">Barangay Details</h2>
  <form method="post" enctype="multipart/form-data">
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
      <span class="field-label">Official site URL (for certificate QR verification)</span>
      <input type="url" name="app_base_url" maxlength="200" placeholder="https://your-site.infinityfreeapp.com" value="<?= h($settings["app_base_url"] ?? "") ?>">
      <span class="hint-text">Use the final HTTPS address of this system. QR codes printed on certificates point here, so set this before issuing live certificates. Leave blank only while testing; the current request domain will be used.</span>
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

    <h2 class="group-title" style="margin-top:22px;">Privacy Notice &amp; Feedback</h2>
    <div class="grid-2">
      <label>
        <span class="field-label">Privacy notice version</span>
        <input name="privacy_notice_version" maxlength="20" value="<?= h($settings["privacy_notice_version"] ?? "1.0") ?>">
        <span class="hint-text">Stored with every new request as proof of which notice the resident agreed to. Increase it (for example 1.1) whenever the notice changes.</span>
      </label>
      <label>
        <span class="field-label">Effective date (optional)</span>
        <input type="date" name="privacy_notice_effective" value="<?= h($settings["privacy_notice_effective"] ?? "") ?>">
        <span class="hint-text">Shown on the Privacy Notice page.</span>
      </label>
    </div>
    <label style="margin-top:14px;">
      <span class="field-label">Survey / feedback link (optional)</span>
      <input type="url" name="survey_url" maxlength="300" placeholder="https://forms.gle/..." value="<?= h($settings["survey_url"] ?? "") ?>">
      <span class="hint-text">Shown as a button after a request is submitted and on the Track Request result. Use an https link to Google Forms, JotForm, or another form tool. The survey is voluntary and opens outside this site. Leave blank to hide the button.</span>
    </label>

    <h2 class="group-title" style="margin-top:22px;">Processing Time Targets (Citizen's Charter)</h2>
    <p class="hint-text" style="margin:0 0 12px;">Shown to residents as the target release date and used to highlight overdue pending requests on the staff dashboard. Counted in working days, skipping the working days and holiday dates below.</p>
    <div class="grid-2">
      <?php
      $procDocLabels = [
          "indigency" => "Certificate of Indigency",
          "clearance" => "Barangay Clearance",
          "residency" => "Certificate of Residency",
          "business" => "Business Clearance",
          "good_moral" => "Certificate of Good Moral Character",
          "jobseeker" => "First-Time Jobseeker Certification",
          "cedula" => "Cedula Certification",
      ];
      foreach ($procDocLabels as $docKey => $docName): ?>
      <label>
        <span class="field-label"><?= h($docName) ?> — working days</span>
        <input type="number" name="processing_days_<?= h($docKey) ?>" min="0" max="30" step="1" value="<?= h((string) processing_days_for($settings, $docKey)) ?>">
      </label>
      <?php endforeach; ?>
    </div>
    <div style="margin-top:14px;">
      <span class="field-label">Working days</span>
      <?php $selectedWd = processing_workdays($settings); ?>
      <div style="display:flex; flex-wrap:wrap; gap:10px 14px; margin-top:4px;">
        <?php foreach ([1 => "Mon", 2 => "Tue", 3 => "Wed", 4 => "Thu", 5 => "Fri", 6 => "Sat", 7 => "Sun"] as $wdNum => $wdLabel): ?>
          <label style="display:inline-flex; align-items:center; gap:6px; font-size:0.88rem; cursor:pointer;">
            <input type="checkbox" name="office_workdays[]" value="<?= $wdNum ?>" style="width:auto;" <?= isset($selectedWd[$wdNum]) ? "checked" : "" ?>>
            <span><?= h($wdLabel) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <label style="margin-top:14px;">
      <span class="field-label">Holiday closures</span>
      <textarea name="office_holidays" rows="12" placeholder="2026-12-25&#10;2026-12-30&#10;2026-12-31"><?= h($settings["office_holidays"] ?? "") ?></textarea>
      <span class="hint-text">One date per line in YYYY-MM-DD format. Target dates skip these dates. Defaults cover Philippine regular holidays and special (non-working) days from Dec 25, 2026 through 2027 (Proclamation No. 1006, s. 2025 and Proclamation No. 1427, s. 2026). EDSA Day (Feb 25) is a special working day, so it is not included. Eid'l Fitr and Eid'l Adha are proclaimed separately — add those dates here once announced. Edit freely for local closures.</span>
    </label>

    <h2 class="group-title" style="margin-top:22px;">Fees, Exemptions &amp; OR</h2>
    <p class="hint-text" style="margin:0 0 12px;">All documents are free by default (PHP 0.00, Free ticked). If the barangay's policy changes, enter its own fee schedule; nothing here is legally hard-coded. The fee is auto-filled when staff approves a request and can be waived with an exemption reason. No online payment is collected — OR numbers are recorded at the counter and are optional (one OR may cover several documents).</p>
    <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:0.86rem;">
        <thead>
          <tr>
            <th style="text-align:left; padding:6px 4px; border-bottom:1px solid var(--line);">Document</th>
            <th style="text-align:left; padding:6px 4px; border-bottom:1px solid var(--line);">Fee label</th>
            <th style="text-align:left; padding:6px 4px; border-bottom:1px solid var(--line);">Amount (PHP)</th>
            <th style="text-align:left; padding:6px 4px; border-bottom:1px solid var(--line);">Free</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach (fee_document_names() as $feeDocKey => $feeDocName): ?>
          <?php $feeFree = ((string) ($settings["fee_free_" . $feeDocKey] ?? "1")) === "1"; ?>
          <tr>
            <td style="padding:6px 4px; border-bottom:1px solid var(--line-soft); vertical-align:middle;"><?= h($feeDocName) ?></td>
            <td style="padding:6px 4px; border-bottom:1px solid var(--line-soft);">
              <input type="text" name="fee_label_<?= h($feeDocKey) ?>" maxlength="80" value="<?= h((string) ($settings["fee_label_" . $feeDocKey] ?? "")) ?>" aria-label="<?= h($feeDocName) ?> fee label" style="min-width:170px;">
            </td>
            <td style="padding:6px 4px; border-bottom:1px solid var(--line-soft);">
              <input type="number" name="fee_amount_<?= h($feeDocKey) ?>" min="0" max="99999.99" step="0.01" value="<?= h((string) ($settings["fee_amount_" . $feeDocKey] ?? "0.00")) ?>" aria-label="<?= h($feeDocName) ?> fee amount" style="width:120px;">
            </td>
            <td style="padding:6px 4px; border-bottom:1px solid var(--line-soft); text-align:center; vertical-align:middle;">
              <input type="checkbox" name="fee_free_<?= h($feeDocKey) ?>" value="1" <?= $feeFree ? "checked" : "" ?> aria-label="<?= h($feeDocName) ?> is free" style="width:auto;">
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="hint-text">Tick <strong>Free</strong> to keep a document at PHP 0.00 regardless of the amount field. A fee of 0.00 still displays as free/zero on the public form when Free is ticked.</p>
    <label style="margin-top:14px; display:block;">
      <span class="field-label">Exemption reasons</span>
      <textarea name="fee_exemptions" rows="6" placeholder="RA11261|First-Time Jobseeker (RA 11261)|Unang Beses na Jobseeker (RA 11261)"><?= h((string) ($settings["fee_exemptions"] ?? "")) ?></textarea>
      <span class="hint-text">One per line: <code>CODE | English label | Filipino label</code>. The Filipino label is optional. Staff pick from this list when waiving a fee; fees are shown as waived (PHP 0.00).</span>
    </label>

    <h2 class="group-title" style="margin-top:22px;">Retention &amp; QR Validity</h2>
    <p class="hint-text" style="margin:0 0 12px;">0 = keep forever / no expiry. Purging old records is done from <a href="retention.php">Data Retention</a> (admin only). Verification tombstones keep the minimal QR status (document type, masked name, dates) after old request details are purged.</p>
    <div class="grid-2">
      <label>
        <span class="field-label">QR validity (days, 0 = never expires)</span>
        <input type="number" name="verification_valid_days" min="0" max="3650" step="1" value="<?= h((string) ($settings["verification_valid_days"] ?? "0")) ?>">
        <span class="hint-text">Counted from the certificate issue date.</span>
      </label>
      <label>
        <span class="field-label">Request retention (days)</span>
        <input type="number" name="request_retention_days" min="0" max="3650" step="1" value="<?= h((string) ($settings["request_retention_days"] ?? "0")) ?>">
      </label>
      <label>
        <span class="field-label">Activity log retention (days)</span>
        <input type="number" name="log_retention_days" min="0" max="3650" step="1" value="<?= h((string) ($settings["log_retention_days"] ?? "0")) ?>">
      </label>
      <label>
        <span class="field-label">Verification tombstone retention (days)</span>
        <input type="number" name="verification_retention_days" min="0" max="3650" step="1" value="<?= h((string) ($settings["verification_retention_days"] ?? "0")) ?>">
      </label>
    </div>
    <h2 class="group-title" style="margin-top:22px;">Certificate Verification &amp; Signature</h2>
    <p class="hint-text" style="margin:0 0 12px;">Approved certificates get a verification code, the Punong Barangay signatory snapshot, and a document fingerprint. Scanning the certificate QR code opens <code>verify.php</code> and shows only a minimal validity check (status, document type, masked name, issue date, expiry date).</p>
    <div class="check-card">
      <?php if ($signatureUrl !== ""): ?>
      <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:10px;">
        <img src="<?= h($signatureUrl) ?>" alt="Current Punong Barangay signature" style="max-height:70px; max-width:220px; border:1px solid var(--line); border-radius:8px; background:#fff; padding:6px;">
        <span class="hint-text" style="margin-top:0;">Current signature image. It appears above the Punong Barangay's name on certificates.</span>
      </div>
      <?php endif; ?>
      <label style="display:block; margin-bottom:6px;" for="captain_signature">
        <span class="field-label">Punong Barangay signature image (optional)</span>
      </label>
      <input type="file" id="captain_signature" name="captain_signature" accept="image/png,image/jpeg,image/webp" style="width:100%;">
      <span class="hint-text">PNG, JPG, or WebP up to 512 KB. The file is stored server-side under <code>staff/signatures/</code>; upload a new image to replace it.</span>
      <?php if ($signatureUrl !== ""): ?>
      <label style="display:flex; align-items:flex-start; gap:8px; margin-top:10px; font-size:0.88rem; cursor:pointer;">
        <input type="checkbox" name="remove_signature" value="1" style="width:auto; margin-top:2px;">
        <span>Remove the current signature image when saving.</span>
      </label>
      <?php endif; ?>
    </div>

    <h2 class="group-title" style="margin-top:22px;">Certificate Watermark</h2>
    <div class="check-card">
      <label>
        <input type="checkbox" name="watermark_enabled" value="1" <?= (($settings["watermark_enabled"] ?? "1") === "1") ? "checked" : "" ?>>
        <span>Show the <strong>SAMPLE - NOT VALID</strong> watermark on certificates. Keep this checked while the system is used for demonstration or testing.</span>
      </label>
      <label>
        <input type="checkbox" name="confirm_watermark" value="1">
        <span class="warn-text">If you unchecked the watermark above, I confirm that the barangay has officially authorized live certificate use.</span>
      </label>
    </div>

    <p class="hint-text" style="margin-top:12px;">The certificate images <code>staff/seal.png</code> and <code>staff/bagong.png</code> are files on the server. Upload replacements from <a href="profile.php">Profile &amp; Branding</a> (also used to export/import the barangay profile).</p>

    <div class="actions-row">
      <button type="submit">Save settings</button>
    </div>
  </form>
</section>
<?php
page_bottom();
