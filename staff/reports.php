<?php
// Admin-only grant-ready monthly analytics report for the barangay portal.
// Aggregate statistics only on the page/printout; raw resident detail is
// available only through the logged, formula-safe detail/treasurer CSVs.

require __DIR__ . "/auth.php";
require_once __DIR__ . "/../config/export.php";
require_once __DIR__ . "/../config/settings.php";
require_once __DIR__ . "/../config/verification.php";
require_once __DIR__ . "/../config/schema.php";
require_once __DIR__ . "/../config/reports.php";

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

function reports_scalar(PDO $pdo, string $sql, array $params = []) {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("Reports query failed: " . $e->getMessage());
        return null;
    }
}

function reports_rows(PDO $pdo, string $sql, array $params = []): array {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log("Reports query failed: " . $e->getMessage());
        return [];
    }
}

function reports_collect(
    PDO $pdo,
    array $bounds,
    string $sourceExpr,
    bool $hasFee
): array {
    $start = $bounds["start"];
    $end = $bounds["end"];
    $total = (int) reports_scalar(
        $pdo,
        "SELECT COUNT(*) FROM requests WHERE created_at >= ? AND created_at < ?",
        [$start, $end]
    );
    $status = ["pending" => 0, "approved" => 0, "rejected" => 0];
    foreach (reports_rows(
        $pdo,
        "SELECT status, COUNT(*) AS c FROM requests WHERE created_at >= ? AND created_at < ? GROUP BY status",
        [$start, $end]
    ) as $row) {
        $key = (string) ($row["status"] ?? "");
        if (array_key_exists($key, $status)) {
            $status[$key] = (int) ($row["c"] ?? 0);
        }
    }

    $sources = ["online" => 0, "walk_in" => 0, "unknown" => 0];
    foreach (reports_rows(
        $pdo,
        "SELECT " . $sourceExpr . " AS src, COUNT(*) AS c
         FROM requests WHERE created_at >= ? AND created_at < ? GROUP BY src",
        [$start, $end]
    ) as $row) {
        $src = (string) ($row["src"] ?? "");
        if ($src === "online" || $src === "walk_in") {
            $sources[$src] += (int) ($row["c"] ?? 0);
        } else {
            $sources["unknown"] += (int) ($row["c"] ?? 0);
        }
    }

    $documents = [];
    foreach (reports_rows(
        $pdo,
        "SELECT document_type, COUNT(*) AS c
         FROM requests WHERE created_at >= ? AND created_at < ?
         GROUP BY document_type ORDER BY c DESC, document_type ASC",
        [$start, $end]
    ) as $row) {
        $type = (string) ($row["document_type"] ?? "");
        $documents[] = [
            "type" => $type,
            "label" => verification_document_title($type),
            "count" => (int) ($row["c"] ?? 0),
        ];
    }

    $avgRaw = reports_scalar(
        $pdo,
        "SELECT AVG(TIMESTAMPDIFF(SECOND, created_at, processed_at)) / 3600
         FROM requests
         WHERE created_at >= ? AND created_at < ?
           AND processed_at IS NOT NULL AND processed_at >= created_at",
        [$start, $end]
    );
    $avgHours = ($avgRaw === null || $avgRaw === false || $avgRaw === "") ? null : (float) $avgRaw;

    $senior = (int) reports_scalar(
        $pdo,
        "SELECT COUNT(*) FROM requests
         WHERE created_at >= ? AND created_at < ?
           AND birthdate IS NOT NULL AND birthdate <> '0000-00-00'
           AND TIMESTAMPDIFF(YEAR, birthdate, DATE(created_at)) >= 60",
        [$start, $end]
    );

    $repeat = (int) reports_scalar(
        $pdo,
        "SELECT COUNT(*) FROM (
            SELECT 1 FROM requests
            WHERE created_at >= ? AND created_at < ?
              AND TRIM(first_name) <> '' AND TRIM(last_name) <> ''
              AND birthdate IS NOT NULL AND birthdate <> '0000-00-00'
            GROUP BY LOWER(TRIM(first_name)), LOWER(TRIM(middle_name)), LOWER(TRIM(last_name)), birthdate
            HAVING COUNT(*) >= 2
         ) repeaters",
        [$start, $end]
    );

    $fees = null;
    if ($hasFee) {
        $orExpr = db_has_column($pdo, "requests", "or_number")
            ? "SUM(CASE WHEN or_number IS NOT NULL AND or_number <> '' THEN 1 ELSE 0 END)"
            : "0";
        $rows = reports_rows(
            $pdo,
            "SELECT SUM(CASE WHEN fee_exempt = 1 THEN 1 ELSE 0 END) AS exempt,
                    COALESCE(SUM(CASE WHEN fee_exempt = 1 THEN 0 ELSE COALESCE(fee_amount, 0) END), 0) AS assessed,
                    " . $orExpr . " AS with_or
             FROM requests WHERE created_at >= ? AND created_at < ?",
            [$start, $end]
        );
        $fees = [
            "exempt" => (int) ($rows[0]["exempt"] ?? 0),
            "assessed" => (float) ($rows[0]["assessed"] ?? 0),
            "with_or" => (int) ($rows[0]["with_or"] ?? 0),
        ];
    }

    return [
        "total" => $total,
        "status" => $status,
        "sources" => $sources,
        "documents" => $documents,
        "avgHours" => $avgHours,
        "senior" => $senior,
        "repeat" => $repeat,
        "fees" => $fees,
    ];
}

$settings = get_settings($pdo);
$threshold = 5;
$currentMonth = date("Y-m");
$month = trim((string) ($_GET["month"] ?? $currentMonth));
if (!report_month_valid($month)) {
    $month = $currentMonth;
}
$bounds = report_month_bounds($month);
if ($bounds === null) {
    $month = $currentMonth;
    $bounds = report_month_bounds($month);
}
$preparedBy = (string) ($_SESSION["username"] ?? "");
$barangayName = trim((string) ($settings["barangay_name"] ?? "")) ?: "Barangay";
$addressLine = trim((string) ($settings["address_line"] ?? ""));
$hasSource = db_has_column($pdo, "requests", "source");
$sourceExpr = $hasSource ? "COALESCE(NULLIF(source, ''), 'online')" : "'online'";
$hasFee = db_has_column($pdo, "requests", "fee_amount")
    && db_has_column($pdo, "requests", "fee_exempt");

$export = (string) ($_GET["export"] ?? "");
$start = $bounds["start"];
$end = $bounds["end"];

if ($export === "summary") {
    $m = reports_collect($pdo, $bounds, $sourceExpr, $hasFee);
    $total = $m["total"];
    log_action($pdo, "exported monthly report summary CSV for " . $month);
    csv_send_headers("monthly-report-" . $month . ".csv");
    $out = fopen("php://output", "w");
    csv_write_row($out, ["section", "item", "value", "share"]);
    csv_write_row($out, ["report", "barangay", $barangayName, ""]);
    csv_write_row($out, ["report", "month", $month, ""]);
    csv_write_row($out, ["report", "month_label", $bounds["label"], ""]);
    csv_write_row($out, ["report", "generated_at", date("Y-m-d H:i:s"), ""]);
    csv_write_row($out, ["report", "prepared_by", $preparedBy, ""]);
    csv_write_row($out, ["report", "small_cell_suppression", "cells 1-" . ($threshold - 1) . " shown as <" . $threshold . " (suppressed)", ""]);
    csv_write_row($out, ["kpi", "total_requests", (string) $total, ""]);
    csv_write_row($out, ["kpi", "approved", (string) $m["status"]["approved"], ""]);
    csv_write_row($out, ["kpi", "rejected", (string) $m["status"]["rejected"], ""]);
    csv_write_row($out, ["kpi", "pending", (string) $m["status"]["pending"], ""]);
    csv_write_row($out, [
        "kpi", "average_turnaround_hours",
        $m["avgHours"] === null ? "" : number_format($m["avgHours"], 2, ".", ""),
        $m["avgHours"] === null ? "" : report_format_hours($m["avgHours"]),
    ]);
    foreach (["online" => "Online", "walk_in" => "Walk-in / assisted", "unknown" => "Unknown"] as $key => $label) {
        $count = (int) $m["sources"][$key];
        csv_write_row($out, [
            "source",
            $label,
            report_csv_cell($count, $threshold),
            report_percent_text(report_percent($count, $total, 1, $threshold)),
        ]);
    }
    foreach ($m["documents"] as $doc) {
        csv_write_row($out, [
            "document_type",
            $doc["label"],
            report_csv_cell((int) $doc["count"], $threshold),
            report_percent_text(report_percent((int) $doc["count"], $total, 1, $threshold)),
        ]);
    }
    csv_write_row($out, [
        "equity", "senior_requests_age_60_plus",
        report_csv_cell((int) $m["senior"], $threshold),
        report_percent_text(report_percent((int) $m["senior"], $total, 1, $threshold)),
    ]);
    csv_write_row($out, [
        "equity", "repeat_requesters_2_plus",
        report_csv_cell((int) $m["repeat"], $threshold),
        "",
    ]);
    if ($m["fees"] !== null) {
        $feeHidden = $total > 0 && $total < $threshold;
        csv_write_row($out, [
            "fees", "fee_exempt_requests",
            report_csv_cell((int) $m["fees"]["exempt"], $threshold),
            "",
        ]);
        csv_write_row($out, [
            "fees", "total_fees_assessed_php",
            $feeHidden ? "<" . $threshold . " requests (suppressed)" : number_format((float) $m["fees"]["assessed"], 2, ".", ""),
            "",
        ]);
        csv_write_row($out, [
            "fees", "requests_with_or_number",
            report_csv_cell((int) $m["fees"]["with_or"], $threshold),
            "",
        ]);
    }
    fclose($out);
    exit;
}

if ($export === "detail") {
    $rows = reports_rows(
        $pdo,
        "SELECT * FROM requests WHERE created_at >= ? AND created_at < ?
         ORDER BY created_at ASC, id ASC LIMIT 5000",
        [$start, $end]
    );
    log_action($pdo, "exported monthly report detail CSV for " . $month . " (" . count($rows) . " rows)");
    csv_send_headers("monthly-report-detail-" . $month . ".csv");
    $out = fopen("php://output", "w");
    $detailHeader = [
        "request_number", "created_at", "last_name", "first_name", "middle_name",
        "document_type", "purpose", "details", "sex", "birthdate", "address",
        "status", "source", "remarks", "processed_by", "processed_at",
    ];
    if ($hasFee) {
        $detailHeader = array_merge($detailHeader, [
            "fee_amount", "fee_exempt", "exemption_code", "or_number", "released_at", "released_by",
        ]);
    }
    csv_write_row($out, $detailHeader);
    foreach ($rows as $row) {
        $detailRow = [
            $row["request_number"] ?? "",
            $row["created_at"] ?? "",
            $row["last_name"] ?? "",
            $row["first_name"] ?? "",
            $row["middle_name"] ?? "",
            verification_document_title((string) ($row["document_type"] ?? "")),
            $row["purpose"] ?? "",
            $row["details"] ?? "",
            $row["sex"] ?? "",
            $row["birthdate"] ?? "",
            $row["address"] ?? "",
            $row["status"] ?? "",
            report_source_label((string) ($row["source"] ?? "online")),
            $row["remarks"] ?? "",
            $row["processed_by"] ?? "",
            $row["processed_at"] ?? "",
        ];
        if ($hasFee) {
            $detailRow = array_merge($detailRow, [
                $row["fee_amount"] ?? "",
                ((int) ($row["fee_exempt"] ?? 0) === 1 ? "Yes" : "No"),
                $row["exemption_code"] ?? "",
                $row["or_number"] ?? "",
                $row["released_at"] ?? "",
                $row["released_by"] ?? "",
            ]);
        }
        csv_write_row($out, $detailRow);
    }
    fclose($out);
    exit;
}

if ($export === "treasurer") {
    $from = trim((string) ($_GET["from"] ?? $bounds["start_date"]));
    $to = trim((string) ($_GET["to"] ?? $bounds["end_date"]));
    $range = report_date_range($from, $to);
    if ($range === null) {
        http_response_code(400);
        header("Content-Type: text/plain; charset=UTF-8");
        exit("Invalid date range. Use YYYY-MM-DD with From <= To and a range of at most 366 days.");
    }
    $rows = reports_rows(
        $pdo,
        "SELECT * FROM requests WHERE created_at >= ? AND created_at < ?
         ORDER BY created_at ASC, id ASC LIMIT 5000",
        [$range["start"], $range["end"]]
    );
    log_action($pdo, "exported treasurer reconciliation CSV " . $from . " to " . $to . " (" . count($rows) . " rows)");
    csv_send_headers("treasurer-reconciliation-" . $from . "-to-" . $to . ".csv");
    $out = fopen("php://output", "w");
    csv_write_row($out, [
        "request_number", "created_at", "status", "last_name", "first_name",
        "document_type", "fee_amount", "fee_exempt", "exemption_code", "or_number",
        "released_at", "released_by", "processed_by", "processed_at", "remarks",
    ]);
    foreach ($rows as $row) {
        $feeExempt = "";
        if (array_key_exists("fee_exempt", $row) && $row["fee_exempt"] !== null && $row["fee_exempt"] !== "") {
            $feeExempt = ((int) $row["fee_exempt"]) === 1 ? "Yes" : "No";
        }
        csv_write_row($out, [
            $row["request_number"] ?? "",
            $row["created_at"] ?? "",
            $row["status"] ?? "",
            $row["last_name"] ?? "",
            $row["first_name"] ?? "",
            verification_document_title((string) ($row["document_type"] ?? "")),
            $row["fee_amount"] ?? "",
            $feeExempt,
            $row["exemption_code"] ?? "",
            $row["or_number"] ?? "",
            $row["released_at"] ?? "",
            $row["released_by"] ?? "",
            $row["processed_by"] ?? "",
            $row["processed_at"] ?? "",
            $row["remarks"] ?? "",
        ]);
    }
    fclose($out);
    exit;
}

$m = reports_collect($pdo, $bounds, $sourceExpr, $hasFee);
$total = $m["total"];
$prevMonth = report_shift_month($month, -1);
$nextMonth = report_shift_month($month, 1);
$isCurrentMonth = ($month === $currentMonth);

function reports_url(string $month, array $extra = []): string {
    return "reports.php?" . http_build_query(array_merge(["month" => $month], $extra));
}

page_top("Monthly Report");
?>
<style>
  .report-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
  .report-links { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .month-form { display: flex; gap: 8px; align-items: end; flex-wrap: wrap; }
  .month-form label { width: auto; }
  .month-form input[type="month"] { width: auto; padding: 8px 10px; font-size: 0.9rem; }
  .report-head { border-bottom: 2px solid var(--accent); padding-bottom: 12px; margin-bottom: 14px; }
  .report-head .barangay-title { font-size: 1.1rem; font-weight: 800; color: var(--accent); letter-spacing: 0.02em; }
  .report-head .barangay-sub { font-size: 0.82rem; color: var(--label); margin-top: 2px; }
  .report-head h2 { margin: 10px 0 2px; font-size: 1.05rem; color: var(--ink); }
  .report-meta { display: flex; gap: 16px; flex-wrap: wrap; font-size: 0.82rem; color: var(--label); margin-top: 4px; }
  .kpi-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; }
  @media (max-width: 760px) { .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  .kpi { background: var(--surface-soft); border: 1px solid var(--line-soft); border-radius: 10px; padding: 12px; }
  .kpi .kpi-label { font-size: 0.74rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: var(--label); }
  .kpi .kpi-value { font-size: 1.35rem; font-weight: 800; color: var(--accent); margin-top: 4px; }
  .kpi .kpi-sub { font-size: 0.76rem; color: var(--label); margin-top: 2px; }
  .data-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; table-layout: auto; }
  .data-table th { text-align: left; font-size: 0.76rem; text-transform: uppercase; letter-spacing: 0.04em; color: var(--label); border-bottom: 1px solid var(--line); padding: 6px 8px; }
  .data-table td { padding: 8px 8px; border-bottom: 1px solid var(--line-soft); vertical-align: top; overflow-wrap: anywhere; }
  .data-table td.num, .data-table th.num { text-align: right; white-space: normal; }
  .data-table td.num { font-variant-numeric: tabular-nums; }
  @media (max-width: 600px) {
    .data-table { font-size: 0.82rem; }
    .data-table th, .data-table td { padding: 6px 5px; }
    .data-table th { font-size: 0.68rem; letter-spacing: 0.02em; }
  }
  .report-note { font-size: 0.8rem; color: var(--label); margin: 8px 0 0; }
  .export-box { display: grid; gap: 10px; }
  .export-row { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .range-form { display: flex; gap: 8px; flex-wrap: wrap; align-items: end; }
  .range-form label { width: auto; }
  .range-form input[type="date"] { width: auto; padding: 8px 10px; font-size: 0.86rem; }
  @media print {
    @page { size: A4; margin: 14mm; }
    body { background: #fff; padding: 0; font-size: 11pt; }
    .wrap { max-width: 100%; }
    .top-bar, .no-print, .report-toolbar { display: none !important; }
    .group-card { border: 0; box-shadow: none; padding: 0; margin: 0 0 12px; page-break-inside: avoid; }
    .kpi-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); }
    .kpi { background: #fff; }
  }
</style>

<div class="report-toolbar no-print">
  <div class="report-links">
    <a class="nav-btn" href="admin.php">&larr; Back to admin</a>
    <a class="nav-btn" href="release-log.php">Daily Release Log</a>
    <?php $prevBounds = report_month_bounds($prevMonth); ?>
    <a class="nav-btn" href="<?= h(reports_url($prevMonth)) ?>">&larr; <?= h($prevBounds["label"] ?? $prevMonth) ?></a>
    <?php if (!$isCurrentMonth): ?>
      <?php $nextBounds = report_month_bounds($nextMonth); ?>
      <a class="nav-btn" href="<?= h(reports_url($nextMonth)) ?>"><?= h($nextBounds["label"] ?? $nextMonth) ?> &rarr;</a>
      <a class="nav-btn" href="<?= h(reports_url($currentMonth)) ?>">This month</a>
    <?php endif; ?>
    <form method="get" action="reports.php" class="month-form">
      <label>
        <span class="field-label" style="margin-bottom:3px;">Month</span>
        <input type="month" name="month" value="<?= h($month) ?>" min="2000-01" max="2099-12">
      </label>
      <button type="submit" style="padding:8px 14px;font-size:0.86rem;">View</button>
    </form>
  </div>
  <div class="report-links">
    <button type="button" onclick="window.print()" style="padding:8px 14px;font-size:0.86rem;">Print / Save as PDF</button>
  </div>
</div>

<section class="group-card">
  <div class="report-head">
    <div class="barangay-title"><?= h($barangayName) ?></div>
    <?php if ($addressLine !== ""): ?><div class="barangay-sub"><?= h($addressLine) ?></div><?php endif; ?>
    <h2>Monthly Document Service Report — <?= h($bounds["label"]) ?></h2>
    <div class="report-meta">
      <span>Prepared by: <strong><?= h($preparedBy) ?></strong></span>
      <span>Generated: <?= h(date("F j, Y g:i A")) ?></span>
      <span>Period: <?= h($bounds["start_date"]) ?> to <?= h($bounds["end_date"]) ?></span>
    </div>
  </div>

  <div class="kpi-grid">
    <div class="kpi">
      <div class="kpi-label">Total requests</div>
      <div class="kpi-value"><?= (int) $total ?></div>
      <div class="kpi-sub">Created this month</div>
    </div>
    <div class="kpi">
      <div class="kpi-label">Approved</div>
      <div class="kpi-value"><?= (int) $m["status"]["approved"] ?></div>
      <div class="kpi-sub">Of requests created</div>
    </div>
    <div class="kpi">
      <div class="kpi-label">Rejected</div>
      <div class="kpi-value"><?= (int) $m["status"]["rejected"] ?></div>
      <div class="kpi-sub">Of requests created</div>
    </div>
    <div class="kpi">
      <div class="kpi-label">Pending</div>
      <div class="kpi-value"><?= (int) $m["status"]["pending"] ?></div>
      <div class="kpi-sub">Awaiting action</div>
    </div>
    <div class="kpi">
      <div class="kpi-label">Avg. turnaround</div>
      <div class="kpi-value" style="font-size:1.05rem;"><?= h(report_format_hours($m["avgHours"])) ?></div>
      <div class="kpi-sub">Created to processed</div>
    </div>
  </div>
</section>

<section class="group-card">
  <h2 class="group-title">Request source</h2>
  <?php if (!$hasSource): ?>
    <p class="report-note" style="margin-bottom:8px;">Online / walk-in tracking needs the database upgrade; until then every request is counted as online.</p>
  <?php endif; ?>
  <table class="data-table">
    <thead><tr><th>Source</th><th class="num">Requests</th><th class="num">Share</th></tr></thead>
    <tbody>
      <?php foreach (["online" => "Online", "walk_in" => "Walk-in / assisted", "unknown" => "Unknown"] as $key => $label): ?>
        <?php $count = (int) $m["sources"][$key]; ?>
        <tr>
          <td><?= h($label) ?></td>
          <td class="num"><?= h(report_cell($count, $threshold)) ?></td>
          <td class="num"><?= h(report_percent_text(report_percent($count, $total, 1, $threshold))) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p class="report-note">Cells with 1–<?= (int) ($threshold - 1) ?> are suppressed to reduce re-identification risk.</p>
</section>

<section class="group-card">
  <h2 class="group-title">Top document types</h2>
  <?php if (!$m["documents"]): ?>
    <p class="report-note">No requests were created in <?= h($bounds["label"]) ?>.</p>
  <?php else: ?>
    <table class="data-table">
      <thead><tr><th>Document</th><th class="num">Requests</th><th class="num">Share</th></tr></thead>
      <tbody>
        <?php foreach ($m["documents"] as $doc): ?>
          <tr>
            <td><?= h($doc["label"]) ?></td>
            <td class="num"><?= h(report_cell((int) $doc["count"], $threshold)) ?></td>
            <td class="num"><?= h(report_percent_text(report_percent((int) $doc["count"], $total, 1, $threshold))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
  <p class="report-note">Document types with 1–<?= (int) ($threshold - 1) ?> requests are suppressed.</p>
</section>

<section class="group-card">
  <h2 class="group-title">Equity &amp; repeat requesters</h2>
  <table class="data-table">
    <thead><tr><th>Measure</th><th class="num">Count</th><th class="num">Share of requests</th></tr></thead>
    <tbody>
      <tr>
        <td>Senior citizens (age 60+ at request date)</td>
        <td class="num"><?= h(report_cell((int) $m["senior"], $threshold)) ?></td>
        <td class="num"><?= h(report_percent_text(report_percent((int) $m["senior"], $total, 1, $threshold))) ?></td>
      </tr>
      <tr>
        <td>Repeat requesters (same name and birthdate, 2+ requests this month)</td>
        <td class="num"><?= h(report_cell((int) $m["repeat"], $threshold)) ?></td>
        <td class="num">—</td>
      </tr>
    </tbody>
  </table>
  <p class="report-note">Aggregate counts only; no names or birthdates are shown in this report. Small cells (1–<?= (int) ($threshold - 1) ?>) are suppressed.</p>
</section>

<section class="group-card">
  <h2 class="group-title">Fees &amp; OR summary</h2>
  <?php if ($m["fees"] === null): ?>
    <p class="report-note">Fee, exemption, and OR totals will appear here after the fees/OR fields are enabled by a future database upgrade.</p>
  <?php else: ?>
    <?php $feeHidden = $total > 0 && $total < $threshold; ?>
    <table class="data-table">
      <thead><tr><th>Measure</th><th class="num">Value</th></tr></thead>
      <tbody>
        <tr>
          <td>Fee-exempt requests</td>
          <td class="num"><?= h(report_cell((int) $m["fees"]["exempt"], $threshold)) ?></td>
        </tr>
        <tr>
          <td>Total fees assessed (PHP)</td>
          <td class="num"><?= $feeHidden ? "— (suppressed)" : "₱" . h(number_format((float) $m["fees"]["assessed"], 2)) ?></td>
        </tr>
        <tr>
          <td>Requests with OR number recorded</td>
          <td class="num"><?= h(report_cell((int) $m["fees"]["with_or"], $threshold)) ?></td>
        </tr>
      </tbody>
    </table>
    <?php if ($feeHidden): ?><p class="report-note">Fee totals are hidden when fewer than <?= (int) $threshold ?> requests were created in the month.</p><?php endif; ?>
  <?php endif; ?>
</section>

<section class="group-card no-print">
  <h2 class="group-title">Exports &amp; treasurer reconciliation</h2>
  <div class="export-box">
    <div class="export-row">
      <a class="nav-btn" href="<?= h(reports_url($month, ["export" => "summary"])) ?>">Download monthly summary CSV</a>
      <a class="nav-btn" href="<?= h(reports_url($month, ["export" => "detail"])) ?>" onclick="return confirm('The detail CSV contains resident personal data. Store it securely, limit access, and delete it when no longer needed. Continue?')">Download detail CSV (raw data)</a>
    </div>
    <p class="report-note" style="margin:0;">Monthly CSVs cover <?= h($bounds["label"]) ?>. Exports are admin-only, formula-injection safe, logged in the activity log, and may contain personal data.</p>
    <form method="get" action="reports.php" class="range-form">
      <input type="hidden" name="month" value="<?= h($month) ?>">
      <input type="hidden" name="export" value="treasurer">
      <label>
        <span class="field-label" style="margin-bottom:3px;">From</span>
        <input type="date" name="from" value="<?= h($bounds["start_date"]) ?>" required>
      </label>
      <label>
        <span class="field-label" style="margin-bottom:3px;">To</span>
        <input type="date" name="to" value="<?= h($bounds["end_date"]) ?>" required>
      </label>
      <button type="submit" style="padding:8px 14px;font-size:0.86rem;" onclick="return confirm('The treasurer reconciliation CSV contains resident names and request details. Store it securely. Continue?')">Download treasurer CSV</button>
    </form>
    <p class="report-note" style="margin:0;">Treasurer CSV has one row per request in the date range (max 366 days, capped at 5,000 rows) with fee/exemption/OR columns ready for the treasurer's records.</p>
  </div>
</section>

<p class="report-note">Internal administrative report — aggregate statistics only. Save the printed PDF securely; re-check figures against the database before submitting to funders or external partners.</p>
<?php
page_bottom();
