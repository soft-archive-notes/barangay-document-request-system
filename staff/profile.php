<?php
// Admin-only white-label profile export/import and certificate branding uploads.
// Profile JSON carries public barangay configuration only; never secrets,
// staff accounts, resident data, logs, or server-side signature files.

require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/profile.php";
require_once __DIR__ . "/../config/verification.php";

enforce_session_timeout($pdo);
date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}
if (($_SESSION["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Admins only.");
}

$settings = get_settings($pdo);
$error = "";
$actor = (string) ($_SESSION["username"] ?? "admin");

function profile_branding_preview(string $file, string $label): string {
    $path = __DIR__ . "/" . $file;
    if (is_file($path) && (int) @filesize($path) > 0) {
        $version = (@filemtime($path) ?: 0) . "-" . substr((string) @md5_file($path), 0, 8);
        $src = $file . "?v=" . rawurlencode($version);
        return '<img class="logo-preview" src="' . h($src) . '" alt="' . h($label) . '">';
    }
    return '<div class="logo-placeholder">' . h($label) . '<br><small>No image yet</small></div>';
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_token();
    $action = (string) ($_POST["action"] ?? "");

    if ($action === "export") {
        log_action($pdo, "exported barangay profile");
        header("Content-Type: application/json; charset=utf-8");
        header('Content-Disposition: attachment; filename="barangay-profile-' . date("Ymd-His") . '.json"');
        header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
        header("Pragma: no-cache");
        header("X-Content-Type-Options: nosniff");
        echo profile_export_json($settings);
        exit;
    }

    if ($action === "import") {
        $json = "";
        $file = $_FILES["profile_file"] ?? null;
        if (is_array($file) && (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadErr = (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE);
            $size = (int) ($file["size"] ?? 0);
            $tmp = (string) ($file["tmp_name"] ?? "");
            if ($uploadErr !== UPLOAD_ERR_OK) {
                $error = "The profile file could not be uploaded. Please try again.";
            } elseif ($size <= 0 || $size > 100 * 1024) {
                $error = "Profile JSON must be 100 KB or smaller.";
            } elseif ($tmp === "" || !is_uploaded_file($tmp)) {
                $error = "The profile file could not be uploaded. Please try again.";
            } else {
                $json = (string) file_get_contents($tmp);
            }
        } elseif (trim((string) ($_POST["profile_json"] ?? "")) !== "") {
            $json = (string) $_POST["profile_json"];
        } else {
            $error = "Choose a profile JSON file or paste profile JSON to import.";
        }
        if ($error === "") {
            [$clean, $errors] = profile_import_validate($json);
            if ($errors) {
                $error = implode(" ", $errors);
            } else {
                try {
                    save_settings($pdo, $clean, $actor);
                    log_action($pdo, "imported barangay profile");
                    header("Location: profile.php?imported=1");
                    exit;
                } catch (Throwable $e) {
                    error_log("Profile import failed: " . $e->getMessage());
                    $error = "Could not import the profile right now. Please try again.";
                }
            }
        }
    } elseif ($action === "upload_seal" || $action === "upload_logo") {
        $isSeal = $action === "upload_seal";
        $filename = $isSeal ? "seal.png" : "bagong.png";
        $label = $isSeal ? "Barangay seal" : "Logo";
        $file = $_FILES["image"] ?? null;
        if (!is_array($file) || (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = "Choose a PNG image for the " . $label . ".";
        } else {
            $uploadErr = (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE);
            $size = (int) ($file["size"] ?? 0);
            $tmp = (string) ($file["tmp_name"] ?? "");
            if ($uploadErr !== UPLOAD_ERR_OK) {
                $error = in_array($uploadErr, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                    ? "The image is too large. Use a PNG up to 1 MB."
                    : "The image could not be uploaded. Please try again.";
            } elseif ($size <= 0 || $size > 1024 * 1024) {
                $error = "The image must be a PNG up to 1 MB.";
            } elseif ($tmp === "" || !is_uploaded_file($tmp)) {
                $error = "The image could not be uploaded. Please try again.";
            } else {
                $mime = "";
                if (function_exists("finfo_open")) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    if ($finfo) {
                        $mime = (string) finfo_file($finfo, $tmp);
                    }
                }
                $dimensions = @getimagesize($tmp);
                if ($mime !== "image/png" || !$dimensions || ($dimensions["mime"] ?? "") !== "image/png") {
                    $error = "The " . $label . " must be a valid PNG image.";
                } elseif ((int) $dimensions[0] < 10 || (int) $dimensions[1] < 10
                    || (int) $dimensions[0] > 3000 || (int) $dimensions[1] > 3000) {
                    $error = "The image dimensions must be between 10 and 3000 pixels.";
                } else {
                    $target = __DIR__ . "/" . $filename;
                    $tempTarget = __DIR__ . "/.upload-" . bin2hex(random_bytes(8)) . ".tmp";
                    if (!is_writable(__DIR__) || !move_uploaded_file($tmp, $tempTarget)) {
                        $error = "The image could not be saved on the server. Check that staff/ is writable.";
                    } else {
                        @chmod($tempTarget, 0644);
                        if (!@rename($tempTarget, $target)) {
                            @unlink($tempTarget);
                            $error = "The image could not replace the current " . $label . ".";
                        } else {
                            log_action($pdo, $isSeal ? "uploaded certificate seal" : "uploaded secondary certificate logo");
                            header("Location: profile.php?branding=" . ($isSeal ? "seal" : "logo"));
                            exit;
                        }
                    }
                }
            }
        }
    } else {
        $error = "Unknown profile action.";
    }
}

$messages = [
    "imported" => "Profile imported. Review Barangay Settings, processing times, retention, and watermark mode; upload your signature and certificate images if needed.",
    "seal" => "Barangay seal updated. New and re-opened certificates will use the new image.",
    "logo" => "Secondary certificate logo updated. New and re-opened certificates will use the new image.",
];
$done = isset($_GET["imported"]) ? "imported" : (isset($_GET["branding"]) ? (string) $_GET["branding"] : "");
if (!isset($messages[$done]) || $error !== "") {
    $done = "";
}
$signatureUrl = verification_signature_url($settings);

page_top("Profile & Branding");
?>
<style>
  .profile-ok {
    margin: 0 0 14px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #e7f6ec;
    color: #156936;
    border: 1px solid #b7e0c4;
    font-size: 0.88rem;
  }
  .profile-warn {
    margin: 10px 0 0;
    padding: 10px 12px;
    border-radius: 8px;
    background: #fff6e0;
    color: #8a5300;
    border: 1px solid #f2d18b;
    font-size: 0.84rem;
  }
  .hint-text { display: block; margin-top: 5px; font-size: 0.78rem; color: var(--label); }
  textarea {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: var(--card);
    color: var(--ink);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.78rem;
    line-height: 1.4;
    resize: vertical;
  }
  textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(20, 50, 99, 0.1); }
  .branding-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
  @media (max-width: 640px) { .branding-grid { grid-template-columns: 1fr; } }
  .branding-card { border: 1px solid var(--line-soft); border-radius: 10px; padding: 14px; background: var(--surface-soft); }
  .branding-card h3 { margin: 0 0 8px; font-size: 0.9rem; }
  .logo-preview { display: block; width: 140px; height: 140px; object-fit: contain; background: #fff; border: 1px solid var(--line); border-radius: 8px; padding: 6px; margin-bottom: 10px; }
  .logo-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; width: 140px; height: 140px; border: 1px dashed var(--line); border-radius: 8px; background: #fff; color: var(--label); font-size: 0.78rem; text-align: center; margin-bottom: 10px; }
  .file-row { margin-top: 8px; }
  input[type="file"] { padding: 8px 10px; font-size: 0.84rem; }
  .sig-note { margin-top: 12px; font-size: 0.84rem; color: var(--label); }
</style>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>
<?php if ($done !== ""): ?><p class="profile-ok"><?= h($messages[$done]) ?></p><?php endif; ?>

<div style="margin-bottom:14px; display:flex; gap:10px; flex-wrap:wrap;">
  <a class="nav-btn" href="admin.php">&larr; Back to admin</a>
  <a class="nav-btn" href="settings.php">Barangay Settings</a>
  <a class="nav-btn" href="backup.php">Backup &amp; Continuity</a>
  <a class="nav-btn" href="release-log.php">Daily Release Log</a>
</div>

<section class="group-card">
  <h2 class="group-title">Export Barangay Profile</h2>
  <p class="hint-text" style="margin:0 0 12px;">Download a JSON profile with the barangay identity, officials, privacy notice metadata, survey link, processing targets, retention windows, QR validity, and watermark mode. The file is safe to share with another barangay setting up a fresh install: it excludes the QR signing key, audit anchor, signature image filename, backup timestamp, staff accounts, requests, resident data, logs, and server files.</p>
  <form method="post">
    <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="export">
    <div class="actions-row" style="justify-content:flex-start; margin-top:0;">
      <button type="submit">Download profile JSON</button>
    </div>
  </form>
</section>

<section class="group-card">
  <h2 class="group-title">Import Barangay Profile</h2>
  <p class="hint-text" style="margin:0 0 12px;">Import a profile JSON exported from this portal. Importing replaces the public settings above but keeps your server's QR signing key, audit anchor, signature image, staff accounts, requests, logs, and certificate image files. Fields missing from a partial profile fall back to sample defaults.</p>
  <form method="post" enctype="multipart/form-data" onsubmit="return confirm('Import this profile and replace the current barangay settings?');">
    <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
    <input type="hidden" name="action" value="import">
    <label>
      <span class="field-label">Profile JSON file (maximum 100 KB)</span>
      <input type="file" name="profile_file" accept=".json,application/json">
    </label>
    <label style="margin-top:12px;">
      <span class="field-label">Or paste profile JSON</span>
      <textarea name="profile_json" rows="5" maxlength="102400" placeholder='{"format":"barangay-portal-profile","version":1,"settings":{...}}'></textarea>
    </label>
    <div class="profile-warn">Only import profiles you trust. Profiles include the watermark mode; if a profile disables the <strong>SAMPLE - NOT VALID</strong> watermark, confirm the barangay has officially authorized live certificates and review it in Barangay Settings.</div>
    <div class="actions-row" style="justify-content:flex-start;">
      <button type="submit">Import profile</button>
    </div>
  </form>
</section>

<section class="group-card">
  <h2 class="group-title">Certificate Images</h2>
  <p class="hint-text" style="margin:0 0 12px;">Upload replacement PNG images for the certificate header. Images are saved as <code>staff/seal.png</code> and <code>staff/bagong.png</code>; certificate URLs are cache-busted automatically so browsers pick up the new file. Valid PNG, maximum 1 MB, 10–3000 pixels per side.</p>
  <div class="branding-grid">
    <div class="branding-card">
      <h3>Barangay seal (left)</h3>
      <?= profile_branding_preview("seal.png", "Barangay seal") ?>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="upload_seal">
        <label>
          <span class="field-label">Replace seal PNG</span>
          <input type="file" name="image" accept="image/png" required>
        </label>
        <div class="actions-row" style="justify-content:flex-start;">
          <button type="submit" onclick="return confirm('Replace the current barangay seal image?')">Upload seal</button>
        </div>
      </form>
    </div>
    <div class="branding-card">
      <h3>Secondary logo (right)</h3>
      <?= profile_branding_preview("bagong.png", "Logo") ?>
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="token" value="<?= h(csrf_token()) ?>">
        <input type="hidden" name="action" value="upload_logo">
        <label>
          <span class="field-label">Replace logo PNG</span>
          <input type="file" name="image" accept="image/png" required>
        </label>
        <div class="actions-row" style="justify-content:flex-start;">
          <button type="submit" onclick="return confirm('Replace the current secondary logo image?')">Upload logo</button>
        </div>
      </form>
    </div>
  </div>
  <p class="sig-note">The Punong Barangay signature image remains under <a href="settings.php">Barangay Settings</a>. Old certificate images are not snapshotted; already-issued certificates reprint with the current seal/logo files.</p>
</section>
<?php
page_bottom();
