<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/schema.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/certificate_render.php";

enforce_session_timeout($pdo);

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

$role = strtolower((string) ($_SESSION["role"] ?? "staff"));
if ($role !== "admin" && $role !== "staff") {
    http_response_code(403);
    exit("Authorized staff only.");
}

date_default_timezone_set("Asia/Manila");

$requestId = (int) ($_GET["id"] ?? $_POST["id"] ?? 0);
if ($requestId <= 0) {
    http_response_code(400);
    exit("Missing request id.");
}

// Load the request row.
$stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ?");
$stmt->execute([$requestId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$r) {
    http_response_code(404);
    exit("Request not found.");
}

$docLabels = [
    "indigency"  => "Certificate of Indigency",
    "clearance"  => "Barangay Clearance",
    "residency"  => "Certificate of Residency",
    "business"   => "Barangay Business Clearance",
    "good_moral" => "Certificate of Good Moral Character",
    "jobseeker"  => "First-Time Jobseeker Certification",
    "cedula"     => "Certification for Cedula",
];
$docLabel = $docLabels[$r["document_type"] ?? "indigency"] ?? "Barangay Document";

$settings = get_settings($pdo);
$staffDir = __DIR__;

$error = "";
$preview = "";
$showPreview = false;
$posted = false;
$reason = "";

// Handle POST actions: preview or save.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $posted = true;
    $action = (string) ($_POST["action"] ?? "");

    $first     = trim((string) ($_POST["first_name"] ?? ""));
    $middle    = trim((string) ($_POST["middle_name"] ?? ""));
    $last      = trim((string) ($_POST["last_name"] ?? ""));
    $sex       = trim((string) ($_POST["sex"] ?? ""));
    $birthdate = trim((string) ($_POST["birthdate"] ?? ""));
    $address   = trim((string) ($_POST["address"] ?? ""));
    $purpose   = trim((string) ($_POST["purpose"] ?? ""));
    $details   = trim((string) ($_POST["details"] ?? ""));
    $reason    = trim((string) ($_POST["reason"] ?? ""));
    $isEdit    = ($r["status"] === "approved");

    // Validation.
    if ($first === "") { $error = "First name is required."; }
    elseif ($last === "") { $error = "Last name is required."; }
    elseif ($sex === "") { $error = "Sex is required."; }
    elseif ($birthdate === "") { $error = "Birthdate is required."; }
    elseif ($address === "") { $error = "Address is required."; }
    elseif ($purpose === "") { $error = "Purpose is required."; }
    elseif ($isEdit && $reason === "") { $error = "A reason is required when editing an approved certificate."; }

    // Build edited row for preview/save.
    $edited = $r;
    $edited["first_name"] = $first;
    $edited["middle_name"] = $middle;
    $edited["last_name"] = $last;
    $edited["sex"] = $sex;
    $edited["birthdate"] = $birthdate;
    $edited["address"] = $address;
    $edited["purpose"] = $purpose;
    $edited["details"] = $details;

    if ($error === "" && ($action === "preview" || $action === "save")) {
        $showPreview = true;
        $preview = render_certificate_body($edited, $settings, $staffDir);
    }

    if ($error === "" && $action === "save") {
        $oldValues = json_encode([
            "first_name" => $r["first_name"] ?? "",
            "middle_name" => $r["middle_name"] ?? "",
            "last_name" => $r["last_name"] ?? "",
            "sex" => $r["sex"] ?? "",
            "birthdate" => $r["birthdate"] ?? "",
            "address" => $r["address"] ?? "",
            "purpose" => $r["purpose"] ?? "",
            "details" => $r["details"] ?? "",
        ]);
        $newValues = json_encode([
            "first_name" => $first,
            "middle_name" => $middle,
            "last_name" => $last,
            "sex" => $sex,
            "birthdate" => $birthdate,
            "address" => $address,
            "purpose" => $purpose,
            "details" => $details,
        ]);
        $oldCode = (string) ($r["verification_code"] ?? "");
        $oldCodeValid = verification_code_is_valid($oldCode) ? $oldCode : null;

        $saved = false;
        $pdo->beginTransaction();
        try {
            // Record the edit history.
            $editStmt = $pdo->prepare(
                "INSERT INTO certificate_edits
                 (request_id, edited_by, edited_at, reason, old_values, new_values, old_verification_code, new_verification_code)
                 VALUES (?, ?, NOW(), ?, ?, ?, ?, ?)"
            );
            $editStmt->execute([
                $requestId,
                (string) ($_SESSION["username"] ?? ""),
                $reason,
                $oldValues,
                $newValues,
                $oldCodeValid,
                null,
            ]);
            $editId = (int) $pdo->lastInsertId();

            // Update the request with corrected customer details.
            $updateStmt = $pdo->prepare(
                "UPDATE requests
                 SET first_name = ?, middle_name = ?, last_name = ?, sex = ?,
                     birthdate = ?, address = ?, purpose = ?, details = ?
                 WHERE id = ?"
            );
            $updateStmt->execute([
                $first, $middle, $last, $sex,
                $birthdate !== "" ? $birthdate : null,
                $address, $purpose, $details,
                $requestId,
            ]);

            // Re-issue verification code/fingerprint for the corrected certificate.
            $verifiedRow = verification_ensure_for_request($pdo, $requestId, $r["status"] === "approved");
            $newCode = null;
            if ($verifiedRow !== null) {
                $newCode = (string) ($verifiedRow["verification_code"] ?? "");
                $r = $verifiedRow;
            }

            // Link the new verification code to the edit record.
            if ($newCode !== null) {
                $linkStmt = $pdo->prepare(
                    "UPDATE certificate_edits SET new_verification_code = ? WHERE id = ?"
                );
                $linkStmt->execute([$newCode, $editId]);
            }

            // Activity log.
            log_action($pdo, "edited certificate details", $r["request_number"] ?? "");

            $pdo->commit();
            $saved = true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Certificate edit failed: " . $e->getMessage());
            if (db_table_columns($pdo, "certificate_edits") === []) {
                $error = "The database is missing the certificate_edits table. Ask an admin to open Staff accounts → Database Upgrade, then try again.";
            } else {
                $error = "Could not save the edit. Please try again.";
            }
        }
        if ($saved) {
            header("Location: edit-certificate.php?id=" . $requestId . "&saved=1");
            exit;
        }
    }
}

// Load fresh row for display (in case it was updated).
$stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ?");
$stmt->execute([$requestId]);
$r = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$r) {
    http_response_code(404);
    exit("Request not found.");
}

// Build preview if not already built (initial GET view).
if (!$showPreview) {
    $preview = render_certificate_body($r, $settings, $staffDir);
    $showPreview = true;
}

$token = h(csrf_token());
$isApproved = ($r["status"] === "approved");

// Default form values: keep what was just submitted after a preview or
// validation error so the resident/staff edits are not lost.
if ($posted) {
    $first     = h($first);
    $middle    = h($middle);
    $last      = h($last);
    $sex       = h($sex);
    $birthdate = h($birthdate);
    $address   = h($address);
    $purpose   = h($purpose);
    $details   = h($details);
    $reasonVal = h($reason);
} else {
    $first     = h($r["first_name"] ?? "");
    $middle    = h($r["middle_name"] ?? "");
    $last      = h($r["last_name"] ?? "");
    $sex       = h($r["sex"] ?? "");
    $birthdate = h($r["birthdate"] ?? "");
    $address   = h($r["address"] ?? "");
    $purpose   = h($r["purpose"] ?? "");
    $details   = h($r["details"] ?? "");
    $reasonVal = "";
}

page_top("Edit Certificate — " . h($r["request_number"]));
?>
<style>
  .preview-wrap { border: 1px solid var(--line); border-radius: 12px; padding: 16px; background: var(--card); margin-top: 16px; }
  .preview-title { font-weight: 700; margin-bottom: 10px; font-size: 0.9rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--label); }
  .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 16px; margin-bottom: 14px; }
  @media (max-width: 640px) { .form-grid { grid-template-columns: 1fr; } }
  .field { margin-bottom: 0; }
  .reason-field { margin-top: 10px; }
  .actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 14px; }
  .btn-secondary { background: var(--surface-soft); color: var(--accent); border: 1px solid var(--line); }
  .btn-secondary:hover { border-color: var(--accent); background: var(--card); }
  .saved-msg { margin: 10px 0 0; padding: 10px 12px; border-radius: 8px; background: #e7f6ec; color: #156936; border: 1px solid #b7e0c4; font-size: 0.88rem; }
  .cert-preview-scroll { border: 1px solid #ddd; border-radius: 8px; padding: 12px; background: #eef1f5; overflow-x: auto; }
  .cert-sheet {
    position: relative; overflow: hidden; width: 8.5in; min-height: 11in; margin: 0 auto; padding: .45in;
    background: #fff; color: #000; font-family: "Times New Roman", serif; font-size: 16px; line-height: 1.6;
    -webkit-print-color-adjust: exact; print-color-adjust: exact;
  }
  .cert-sheet header { display: flex; align-items: center; justify-content: space-between; text-align: center; border-bottom: 5px double #5f8a3c; padding-bottom: 10px; }
  .cert-sheet header h2 { margin: 2px 0; font-size: 18px; }
  .cert-sheet .logo { width: 1.15in; height: 1.15in; object-fit: contain; }
  .cert-sheet .logo.empty, .cert-sheet .empty { border: 1px dashed #999; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 11px; color: #777; }
  .cert-sheet .motto { font: bold 22px Arial, sans-serif; }
  .cert-sheet .body { display: flex; }
  .cert-sheet aside { width: 2.05in; flex: none; border-right: 5px double #5f8a3c; padding: 8px 8px 0 0; font-size: 12px; min-height: 9.6in; }
  .cert-sheet aside p { margin: 0 0 9px; }
  .cert-sheet section { flex: 1; padding: 12px 0 0 .22in; font-size: 16px; line-height: 1.6; }
  .cert-sheet h1 { text-align: center; font-size: 27px; margin: 0 0 6px; }
  .cert-sheet h1.long { font-size: 21px; }
  .cert-sheet .for { border: 1px solid #000; border-radius: 8px; padding: 4px 10px; text-align: center; font-weight: bold; text-transform: uppercase; }
  .cert-sheet .ref-line { text-align: center; font-size: 11px; margin: -3px 0 8px; letter-spacing: 0.02em; }
  .cert-sheet section p { margin: 0 0 8px; }
  .cert-sheet .text { text-indent: .5in; text-align: justify; }
  .cert-sheet .blank { display: inline-block; text-indent: 0; min-width: 1in; padding: 0 8px; border-bottom: 1px solid #000; text-align: center; font-weight: bold; }
  .cert-sheet .sign { width: 3.2in; border-top: 1px solid #000; margin-top: .42in; line-height: 1.3; }
  .cert-sheet .captain { margin: .35in 0 0 auto; width: 3.1in; text-align: center; line-height: 1.3; }
  .cert-sheet .captain-sign { display: block; max-height: .6in; max-width: 2.2in; margin: 0 auto 2px; object-fit: contain; }
  .cert-sheet .verify-block { display: flex; align-items: center; gap: .12in; width: 100%; max-width: 5.2in; margin: .16in 0 0 auto; padding-top: 8px; border-top: 1px solid #000; line-height: 1.28; }
  .cert-sheet .verify-qr { flex: none; width: 1.55in; height: 1.55in; padding: .10in; border: 1px solid #000; background: #fff; }
  .cert-sheet .verify-qr img, .cert-sheet .verify-qr canvas { display: block; width: 100% !important; height: 100% !important; }
  .cert-sheet .verify-text { min-width: 0; font-size: 9.5px; text-align: left; overflow-wrap: anywhere; }
  .cert-sheet .verify-text strong { font-size: 10.5px; letter-spacing: 0.03em; }
  .cert-sheet .verify-site { font-weight: bold; font-size: 9.5px; overflow-wrap: anywhere; }
  .cert-sheet .verify-fp { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: 10.5px; font-weight: bold; letter-spacing: 0.05em; }
  .cert-sheet .verify-url { display: block; margin-top: 3px; font-size: 7.2px; line-height: 1.2; color: #333; word-break: break-all; }
  .cert-sheet .sample { position: absolute; top: 45%; left: 0; width: 100%; text-align: center; transform: rotate(-35deg); font: bold 64px Arial, sans-serif; color: rgba(200,0,0,.18); pointer-events: none; }
</style>
<?php
if ($error !== "") {
    echo '<p class="error">' . h($error) . '</p>';
}
if (isset($_GET["saved"]) && $_GET["saved"] === "1") {
    echo '<p class="saved-msg">Certificate details saved and regenerated. The previous version is recorded in the edit history.</p>';
}
?>
<section class="group-card">
  <h2 class="group-title">Edit Certificate Details</h2>
  <p class="muted" style="margin:0 0 14px;">Reference: <code><?= h($r["request_number"]) ?></code> &middot; Document: <?= h($docLabel) ?> &middot; Status: <strong><?= h(ucfirst($r["status"])) ?></strong></p>
  <form method="post" action="edit-certificate.php?id=<?= $requestId ?>">
    <input type="hidden" name="token" value="<?= $token ?>">
    <input type="hidden" name="id" value="<?= $requestId ?>">
    <div class="form-grid">
      <div class="field">
        <label><span class="field-label">First Name <span style="color:var(--bad);">*</span></span></label>
        <input name="first_name" value="<?= $first ?>" required>
      </div>
      <div class="field">
        <label><span class="field-label">Middle Name</span></label>
        <input name="middle_name" value="<?= $middle ?>">
      </div>
      <div class="field">
        <label><span class="field-label">Last Name <span style="color:var(--bad);">*</span></span></label>
        <input name="last_name" value="<?= $last ?>" required>
      </div>
      <div class="field">
        <label><span class="field-label">Sex <span style="color:var(--bad);">*</span></span></label>
        <select name="sex" required>
          <option value="" selected disabled>Select</option>
          <option value="Male" <?= $sex === "Male" ? "selected" : "" ?>>Male</option>
          <option value="Female" <?= $sex === "Female" ? "selected" : "" ?>>Female</option>
        </select>
      </div>
      <div class="field">
        <label><span class="field-label">Birthdate <span style="color:var(--bad);">*</span></span></label>
        <input type="date" name="birthdate" value="<?= $birthdate ?>" required>
      </div>
      <div class="field">
        <label><span class="field-label">Address <span style="color:var(--bad);">*</span></span></label>
        <input name="address" value="<?= $address ?>" required>
      </div>
      <div class="field">
        <label><span class="field-label">Purpose <span style="color:var(--bad);">*</span></span></label>
        <input name="purpose" value="<?= $purpose ?>" required>
      </div>
      <div class="field">
        <label><span class="field-label">Additional Details</span></label>
        <textarea name="details" maxlength="255"><?= $details ?></textarea>
      </div>
    </div>
    <?php if ($isApproved): ?>
    <div class="field reason-field">
      <label><span class="field-label">Reason for edit <span style="color:var(--bad);">*</span></span></label>
      <input name="reason" value="<?= $reasonVal ?>" placeholder="Why is this certificate being corrected?" maxlength="255" required>
      <span class="hint">Required when editing an already approved certificate.</span>
    </div>
    <?php endif; ?>
    <div class="actions">
      <button type="submit" name="action" value="preview">Preview</button>
      <button type="submit" name="action" value="save" class="btn-secondary" <?= $isApproved ? '' : '' ?>>Save Changes</button>
      <a class="btn-secondary" href="dashboard.php">Cancel</a>
    </div>
  </form>
</section>

<?php if ($showPreview && $preview !== ""): ?>
<section class="group-card preview-wrap">
  <div class="preview-title">Live Certificate Preview (current settings template)</div>
  <div class="cert-preview-scroll">
    <div class="cert-sheet">
      <?= $preview ?>
    </div>
  </div>
  <p class="hint" style="margin:8px 0 0;">Preview uses the current Barangay Settings template. Saved corrections regenerate the certificate with the same reference number.</p>
</section>
<?php if (str_contains($preview, 'id="verify-qr"')): ?>
<script src="../assets/vendor/qrcode.min.js?v=3"></script>
<script>
(function () {
  var box = document.getElementById("verify-qr");
  if (!box || typeof window.QRCode !== "function") { return; }
  new window.QRCode(box, {
    text: box.getAttribute("data-url") || "",
    width: 600,
    height: 600,
    correctLevel: QRCode.CorrectLevel.L
  });
})();
</script>
<?php endif; ?>
<?php endif; ?>
<?php
page_bottom();