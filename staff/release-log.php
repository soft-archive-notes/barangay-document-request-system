<?php
// Printable daily release log for approved/released requests.
// Available to any signed-in staff member; every page view is logged.

require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/release_log.php";

enforce_session_timeout($pdo);
date_default_timezone_set("Asia/Manila");

if (!isset($_SESSION["staff_id"])) {
    header("Location: login.php");
    exit;
}

$settings = get_settings($pdo);
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay Sample";
$addressLine = trim((string) ($settings["address_line"] ?? ""));
$contactNumbers = trim((string) ($settings["contact_numbers"] ?? ""));

$requestedDate = trim((string) ($_GET["date"] ?? ""));
$bounds = release_log_day_bounds($requestedDate);
if ($bounds === null) {
    $requestedDate = date("Y-m-d");
    $bounds = release_log_day_bounds($requestedDate);
}
if ($bounds === null) {
    $bounds = [
        "date" => date("Y-m-d"),
        "start" => date("Y-m-d") . " 00:00:00",
        "end" => date("Y-m-d", strtotime("+1 day")) . " 00:00:00",
        "label" => date("F j, Y"),
        "weekday" => date("l"),
    ];
}

$hasFeeAmount = db_has_column($pdo, "requests", "fee_amount");
$hasFeeExempt = db_has_column($pdo, "requests", "fee_exempt");
$hasExemptionCode = db_has_column($pdo, "requests", "exemption_code");
$hasOrNumber = db_has_column($pdo, "requests", "or_number");
$hasReleasedAt = db_has_column($pdo, "requests", "released_at");
$hasReleasedBy = db_has_column($pdo, "requests", "released_by");
$hasFeeColumn = $hasFeeAmount || $hasFeeExempt || $hasExemptionCode;
$timeExpr = $hasReleasedAt ? "COALESCE(NULLIF(released_at, ''), processed_at)" : "processed_at";

$rows = [];
$error = "";
try {
    $stmt = $pdo->prepare(
        "SELECT * FROM requests
         WHERE status = 'approved'
           AND " . $timeExpr . " >= ? AND " . $timeExpr . " < ?
         ORDER BY " . $timeExpr . " ASC, id ASC"
    );
    $stmt->execute([$bounds["start"], $bounds["end"]]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Release log query failed: " . $e->getMessage());
    $error = "Could not load the release log right now.";
}

if ($error === "") {
    log_action($pdo, "viewed daily release log for " . $bounds["date"]);
}

$actor = (string) ($_SESSION["username"] ?? "staff");
$isAdmin = (($_SESSION["role"] ?? "") === "admin");
$prevDate = release_log_shift_date($bounds["date"], -1);
$nextDate = release_log_shift_date($bounds["date"], 1);
$todayDate = date("Y-m-d");

page_top("Daily Release Log");
?>
<style>
  .release-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
  }
  .release-links { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .date-form { display: flex; gap: 8px; align-items: flex-end; flex-wrap: wrap; }
  .date-form label { width: auto; }
  .date-form input[type="date"] { width: auto; padding: 8px 10px; font-size: 0.86rem; }
  .release-head {
    text-align: center;
    border-bottom: 2px solid #000;
    padding-bottom: 10px;
    margin-bottom: 12px;
  }
  .release-head .brgy { font-size: 1.15rem; font-weight: 800; letter-spacing: 0.03em; }
  .release-head .addr { font-size: 0.82rem; color: var(--label); margin-top: 2px; }
  .release-head h2 { margin: 10px 0 3px; font-size: 1.08rem; letter-spacing: 0.08em; }
  .release-head .meta { font-size: 0.84rem; color: var(--label); }
  .release-summary { font-size: 0.86rem; margin: 0 0 10px; color: var(--label); }
  .release-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
  .release-table th, .release-table td {
    border: 1px solid #64748b;
    padding: 5px 7px;
    vertical-align: top;
    text-align: left;
    overflow-wrap: anywhere;
  }
  .release-table th {
    background: #eef2f7;
    font-size: 0.72rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
  }
  .release-table td.num, .release-table th.num { text-align: center; white-space: nowrap; }
  .release-table td.time { white-space: nowrap; }
  .release-empty { text-align: center; padding: 22px 10px; color: var(--label); border: 1px dashed var(--line); border-radius: 8px; font-size: 0.9rem; }
  .release-note { font-size: 0.78rem; color: var(--label); margin: 8px 0 0; }
  .sign-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 32px; margin-top: 34px; }
  .sign-box { font-size: 0.84rem; text-align: center; padding-top: 6px; }
  .sign-line { border-bottom: 1px solid #000; height: 28px; margin: 0 8px 5px; }
  .sign-role { font-weight: 700; }
  .sign-name { color: var(--label); font-size: 0.78rem; margin-top: 2px; }
  @media print {
    @page { size: A4 portrait; margin: 12mm; }
    body { background: #fff; padding: 0; font-size: 10pt; color: #000; }
    .wrap { max-width: 100%; }
    .top-bar, .no-print { display: none !important; }
    .group-card { border: 0; box-shadow: none; padding: 0; margin: 0; border-radius: 0; }
    .release-head .addr, .release-head .meta, .release-summary, .release-note, .sign-name { color: #000; }
    .release-table { font-size: 8.6pt; }
    .release-table th { background: #eee !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; font-size: 7.2pt; }
    .release-table th, .release-table td { padding: 3px 5px; }
    .release-table thead { display: table-header-group; }
    .release-table tr { page-break-inside: avoid; }
    .sign-grid { page-break-inside: avoid; margin-top: 24px; }
  }
</style>

<div class="release-toolbar no-print">
  <div class="release-links">
    <a class="nav-btn" href="dashboard.php">&larr; Back to requests</a>
    <?php if ($isAdmin): ?><a class="nav-btn" href="admin.php">Staff &amp; Settings</a><?php endif; ?>
    <a class="nav-btn" href="release-log.php?date=<?= h($prevDate) ?>">&larr; Previous day</a>
    <?php if ($bounds["date"] !== $todayDate): ?>
      <a class="nav-btn" href="release-log.php?date=<?= h($nextDate) ?>">Next day &rarr;</a>
      <a class="nav-btn" href="release-log.php">Today</a>
    <?php endif; ?>
    <form method="get" action="release-log.php" class="date-form">
      <label>
        <span class="field-label" style="margin-bottom:3px;">Date</span>
        <input type="date" name="date" value="<?= h($bounds["date"]) ?>" required>
      </label>
      <button type="submit" style="padding:8px 14px;font-size:0.86rem;">View</button>
    </form>
  </div>
  <div class="release-links">
    <button type="button" onclick="window.print()" style="padding:8px 14px;font-size:0.86rem;">Print / Save as PDF</button>
  </div>
</div>

<?php if ($error !== ""): ?><p class="error"><?= h($error) ?></p><?php endif; ?>

<section class="group-card">
  <div class="release-head">
    <div class="brgy"><?= h($barangayName) ?></div>
    <?php if ($addressLine !== ""): ?><div class="addr"><?= h($addressLine) ?></div><?php endif; ?>
    <?php if ($contactNumbers !== ""): ?><div class="addr"><?= h($contactNumbers) ?></div><?php endif; ?>
    <h2>DAILY RELEASE LOG</h2>
    <div class="meta">
      <?= h($bounds["weekday"]) ?>, <?= h($bounds["label"]) ?>
      &middot; Generated <?= h(date("F j, Y g:i A")) ?> by <?= h($actor) ?>
    </div>
  </div>

  <p class="release-summary">
    Approved/released requests for this day: <strong><?= count($rows) ?></strong>
  </p>

  <?php if (!$rows): ?>
    <div class="release-empty">No approved/released requests recorded for <?= h($bounds["label"]) ?>.</div>
  <?php else: ?>
    <table class="release-table">
      <thead>
        <tr>
          <th class="num" style="width:4%;">#</th>
          <th style="width:10%;">Time</th>
          <th style="width:18%;">Reference No.</th>
          <th style="width:22%;">Resident Name</th>
          <th>Document</th>
          <?php if ($hasFeeColumn): ?><th style="width:13%;">Fee / Exemption</th><?php endif; ?>
          <?php if ($hasOrNumber): ?><th style="width:10%;">OR No.</th><?php endif; ?>
          <th style="width:15%;">Released / processed by</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $index => $row):
          $timeValue = "";
          if ($hasReleasedAt && trim((string) ($row["released_at"] ?? "")) !== "") {
              $timeValue = (string) $row["released_at"];
          } elseif (trim((string) ($row["processed_at"] ?? "")) !== "") {
              $timeValue = (string) $row["processed_at"];
          }
          $timeDisplay = $timeValue;
          if ($timeValue !== "") {
              $ts = strtotime($timeValue);
              if ($ts !== false) {
                  $timeDisplay = date("g:i A", $ts);
              }
          }
          $nameParts = array_filter([
              trim((string) ($row["first_name"] ?? "")),
              trim((string) ($row["middle_name"] ?? "")),
              trim((string) ($row["last_name"] ?? "")),
          ], static fn(string $part): bool => $part !== "");
          $fullName = implode(" ", $nameParts);
          $by = trim((string) ($row["processed_by"] ?? ""));
          if ($hasReleasedBy && trim((string) ($row["released_by"] ?? "")) !== "") {
              $by = trim((string) $row["released_by"]);
          }

          $feeText = "—";
          if ($hasFeeExempt && (int) ($row["fee_exempt"] ?? 0) === 1) {
              $feeText = "Waived (PHP 0.00)";
              if ($hasExemptionCode && trim((string) ($row["exemption_code"] ?? "")) !== "") {
                  $feeText .= " — " . trim((string) $row["exemption_code"]);
              }
          } elseif ($hasFeeAmount && $row["fee_amount"] !== null && $row["fee_amount"] !== "") {
              $feeText = "PHP " . number_format((float) $row["fee_amount"], 2);
          }
        ?>
          <tr>
            <td class="num"><?= (int) ($index + 1) ?></td>
            <td class="time"><?= h($timeDisplay) ?></td>
            <td><?= h((string) ($row["request_number"] ?? "")) ?></td>
            <td><?= h($fullName) ?></td>
            <td><?= h(verification_document_title((string) ($row["document_type"] ?? ""))) ?></td>
            <?php if ($hasFeeColumn): ?><td><?= h($feeText) ?></td><?php endif; ?>
            <?php if ($hasOrNumber): ?><td><?= h(trim((string) ($row["or_number"] ?? "")) !== "" ? (string) $row["or_number"] : "—") ?></td><?php endif; ?>
            <td><?= h($by !== "" ? $by : "—") ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <?php if (!$hasFeeColumn && !$hasOrNumber): ?>
    <p class="release-note no-print">Fee, exemption, and OR columns will appear automatically after the fees/OR database upgrade is enabled.</p>
  <?php endif; ?>

  <div class="sign-grid">
    <div class="sign-box">
      <div class="sign-line"></div>
      <div class="sign-role">Prepared by (Barangay Staff)</div>
      <div class="sign-name">Signature over printed name / time released</div>
    </div>
    <div class="sign-box">
      <div class="sign-line"></div>
      <div class="sign-role">Verified by (Barangay Treasurer)</div>
      <div class="sign-name">Signature over printed name / date</div>
    </div>
  </div>

  <p class="release-note">Internal record only — contains resident personal data. Store printed copies securely and dispose of them according to the barangay retention policy.</p>
</section>
<?php
page_bottom();
