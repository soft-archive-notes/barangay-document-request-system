<?php
require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/requests.php";

enforce_session_timeout($pdo);
date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

$docs = request_document_types();
$docLabels = [
    "indigency"  => "Certificate of Indigency",
    "clearance"  => "Barangay Clearance",
    "residency"  => "Certificate of Residency",
    "business"   => "Business Clearance",
    "good_moral" => "Certificate of Good Moral Character",
    "jobseeker"  => "First-Time Jobseeker Certification",
    "cedula"     => "Cedula Certification",
];

$old = [
    "document_type" => "", "purpose" => "", "first" => "", "middle" => "", "last" => "",
    "sex" => "", "birthdate" => "", "address" => "", "details" => "", "consent" => "",
    "guardian_name" => "", "guardian_relationship" => "", "guardian_contact" => "", "guardian_consent" => "",
];
$errors = [];
$formError = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $old = [
        "document_type" => trim((string) ($_POST["document_type"] ?? "")),
        "purpose" => trim((string) ($_POST["purpose"] ?? "")),
        "first" => trim((string) ($_POST["first"] ?? "")),
        "middle" => trim((string) ($_POST["middle"] ?? "")),
        "last" => trim((string) ($_POST["last"] ?? "")),
        "sex" => trim((string) ($_POST["sex"] ?? "")),
        "birthdate" => trim((string) ($_POST["birthdate"] ?? "")),
        "address" => trim((string) ($_POST["address"] ?? "")),
        "details" => trim((string) ($_POST["details"] ?? "")),
        "consent" => !empty($_POST["consent"]) ? "1" : "",
        "guardian_name" => trim((string) ($_POST["guardian_name"] ?? "")),
        "guardian_relationship" => trim((string) ($_POST["guardian_relationship"] ?? "")),
        "guardian_contact" => trim((string) ($_POST["guardian_contact"] ?? "")),
        "guardian_consent" => !empty($_POST["guardian_consent"]) ? "1" : "",
    ];
    [$data, $errors] = request_validate($_POST, true);
    if (!$errors) {
        try {
            $created = request_create($pdo, $data, "walk_in");
            log_action($pdo, "assisted request", $created["reference"]);
            header("Location: claim-stub.php?id=" . $created["id"] . "&created=1");
            exit;
        } catch (Throwable $e) {
            error_log("Assisted request creation failed: " . $e->getMessage());
            $formError = "Could not save the request right now. Please try again.";
        }
    } else {
        $formError = "Please fix the highlighted fields.";
    }
}

$selectedType = isset($docs[$old["document_type"]]) ? $old["document_type"] : "";
$purposeList = $selectedType !== "" ? $docs[$selectedType] : [];
if ($old["purpose"] !== "" && !in_array($old["purpose"], $purposeList, true)) {
    $old["purpose"] = "";
}

page_top("New walk-in request");
?>
<style>
  .field-error { margin: 5px 0 0; color: var(--bad); font-size: 0.82rem; font-weight: 600; }
  .req-note { margin: 0 0 14px; padding: 10px 12px; border-radius: 8px; background: var(--surface-soft); border: 1px solid var(--line-soft); font-size: 0.88rem; color: var(--label); }
  textarea { width: 100%; min-height: 80px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; font: inherit; font-size: 0.95rem; }
  .check-row { display: flex; align-items: flex-start; gap: 10px; margin-top: 12px; font-size: 0.9rem; color: var(--ink); font-weight: 600; }
  .check-row input[type="checkbox"] { width: 20px; height: 20px; margin: 2px 0 0; flex: none; }
  .warn-text { margin: 8px 0 0; padding: 8px 10px; border-radius: 8px; background: #fff6e0; border: 1px solid #f2d18b; color: #8a5300; font-size: 0.82rem; font-weight: 600; }
  .req-actions { display: flex; flex-wrap: wrap; gap: 10px; justify-content: flex-end; margin-top: 16px; }
  .req-actions .btn-secondary { background: var(--card); color: var(--accent); border: 1px solid var(--line); text-decoration: none; padding: 10px 16px; border-radius: 8px; font-weight: 600; font-size: 0.92rem; display: inline-flex; align-items: center; }
  input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"] { border-color: var(--bad); }
</style>

<div class="top-bar" style="margin-bottom:12px;">
  <a class="nav-btn" href="dashboard.php">&larr; Back to requests</a>
</div>

<section class="group-card">
  <h2 class="group-title" style="margin-bottom:6px;">New request (walk-in / assisted)</h2>
  <p class="req-note">Use this form to encode a request for a resident who walked in or needs help. After saving, the printable paper claim stub opens automatically. Read the Privacy Notice to the resident and tick the consent box only if they agree. For applicants under 18, record the parent/guardian details and confirm their consent in person before saving.</p>

  <?php if ($formError !== ""): ?>
    <p class="error"><?= h($formError) ?></p>
  <?php endif; ?>
  <?php if ($errors): ?>
    <div class="error" role="alert">
      <ul style="margin:0; padding-left:18px;">
        <?php foreach ($errors as $field => $message): ?>
          <li><?= h($message) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="post" action="new-request.php" novalidate>
    <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">

    <div class="grid-2">
      <label>
        <span class="field-label">Document Type *</span>
        <select name="document_type" id="document_type" required aria-invalid="<?= isset($errors["document_type"]) ? "true" : "false" ?>">
          <option value="">Select a document</option>
          <?php foreach ($docLabels as $key => $label): ?>
            <option value="<?= h($key) ?>" <?= $old["document_type"] === $key ? "selected" : "" ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>
        <span class="field-label">Purpose *</span>
        <select name="purpose" id="purpose" required aria-invalid="<?= isset($errors["purpose"]) ? "true" : "false" ?>">
          <option value="">Select a document type first</option>
          <?php foreach ($purposeList as $p): ?>
            <option value="<?= h($p) ?>" <?= $old["purpose"] === $p ? "selected" : "" ?>><?= h($p) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div class="grid-2">
      <label>
        <span class="field-label">First Name *</span>
        <input type="text" name="first" maxlength="100" required value="<?= h($old["first"]) ?>" aria-invalid="<?= isset($errors["first"]) ? "true" : "false" ?>">
      </label>
      <label>
        <span class="field-label">Middle Name (optional)</span>
        <input type="text" name="middle" maxlength="100" value="<?= h($old["middle"]) ?>" placeholder="Leave blank if none">
      </label>
    </div>

    <div class="grid-2">
      <label>
        <span class="field-label">Last Name *</span>
        <input type="text" name="last" maxlength="100" required value="<?= h($old["last"]) ?>" aria-invalid="<?= isset($errors["last"]) ? "true" : "false" ?>">
      </label>
      <label>
        <span class="field-label">Sex *</span>
        <select name="sex" required aria-invalid="<?= isset($errors["sex"]) ? "true" : "false" ?>">
          <option value="">Select</option>
          <option value="Male" <?= $old["sex"] === "Male" ? "selected" : "" ?>>Male</option>
          <option value="Female" <?= $old["sex"] === "Female" ? "selected" : "" ?>>Female</option>
        </select>
      </label>
    </div>

    <div class="grid-2">
      <label>
        <span class="field-label">Birthdate *</span>
        <input type="date" name="birthdate" required value="<?= h($old["birthdate"]) ?>" aria-invalid="<?= isset($errors["birthdate"]) ? "true" : "false" ?>">
        <span style="display:block;margin-top:4px;font-size:0.78rem;line-height:1.35;color:var(--muted);">Minimum age: 15 for Indigency, Residency, Good Moral, and Jobseeker; Clearance 15 only for Employment (first-time jobseeking); Business, Cedula, and other Clearance purposes 18+. Under 18 requires parent/guardian details and confirmed consent.</span>
      </label>
      <label>
        <span class="field-label">Purok / Street Address *</span>
        <input type="text" name="address" maxlength="255" required value="<?= h($old["address"]) ?>" aria-invalid="<?= isset($errors["address"]) ? "true" : "false" ?>">
      </label>
    </div>

    <div class="grid-2">
      <label>
        <span class="field-label">Parent/Guardian name * (required if under 18)</span>
        <input type="text" name="guardian_name" maxlength="100" value="<?= h($old["guardian_name"] ?? "") ?>" aria-invalid="<?= isset($errors["guardian_name"]) ? "true" : "false" ?>">
      </label>
      <label>
        <span class="field-label">Relationship *</span>
        <input type="text" name="guardian_relationship" maxlength="50" value="<?= h($old["guardian_relationship"] ?? "") ?>" aria-invalid="<?= isset($errors["guardian_relationship"]) ? "true" : "false" ?>">
      </label>
    </div>
    <div class="grid-2">
      <label>
        <span class="field-label">Guardian contact number *</span>
        <input type="text" name="guardian_contact" maxlength="50" inputmode="tel" value="<?= h($old["guardian_contact"] ?? "") ?>" aria-invalid="<?= isset($errors["guardian_contact"]) ? "true" : "false" ?>">
      </label>
    </div>

    <label class="check-row" for="guardian_consent">
      <input type="checkbox" id="guardian_consent" name="guardian_consent" value="1" <?= $old["guardian_consent"] === "1" ? "checked" : "" ?>>
      <span>Parent/guardian consent confirmed in person (required if applicant is under 18). *</span>
    </label>
    <p class="warn-text">For minors, staff must confirm the parent/guardian's consent in person before saving and re-confirm at pickup. A checkbox alone does not prove consent; this is a documented limitation.</p>

    <label>
      <span class="field-label">Additional Details (optional, required for Business / Other)</span>
      <textarea name="details" maxlength="255" aria-invalid="<?= isset($errors["details"]) ? "true" : "false" ?>"><?= h($old["details"]) ?></textarea>
    </label>

    <label class="check-row" for="consent">
      <input type="checkbox" id="consent" name="consent" value="1" <?= $old["consent"] === "1" ? "checked" : "" ?>>
      <span>Resident confirmed they read/understood the <a href="../privacy.php" target="_blank" rel="noopener">Privacy Notice</a> and consents to the processing of their personal data. *</span>
    </label>
    <p class="warn-text">Only tick this if the resident agreed. Required.</p>

    <div class="req-actions">
      <a class="btn-secondary" href="dashboard.php">Cancel</a>
      <button type="submit">Save &amp; print claim stub</button>
    </div>
  </form>
</section>

<script>
(function () {
  var docs = <?= json_encode($docs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var typeEl = document.getElementById("document_type");
  var purposeEl = document.getElementById("purpose");
  var current = <?= json_encode($old["purpose"], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  function render() {
    var list = docs[typeEl.value] || [];
    purposeEl.innerHTML = "";
    var ph = document.createElement("option");
    ph.value = "";
    ph.textContent = list.length ? "Select a purpose" : "Select a document type first";
    purposeEl.appendChild(ph);
    list.forEach(function (p) {
      var o = document.createElement("option");
      o.value = p;
      o.textContent = p;
      purposeEl.appendChild(o);
    });
    if (current && list.indexOf(current) !== -1) { purposeEl.value = current; }
    else if (list.length === 1) { purposeEl.value = list[0]; }
    current = "";
  }
  typeEl.addEventListener("change", render);
  render();
})();
</script>
<?php
page_bottom();
