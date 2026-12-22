<?php
// Pure helpers for the admin monthly analytics report and CSV exports.
// No database access here so tests/unit.php can exercise every rule.

function report_month_valid(string $month): bool {
    return (bool) preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month);
}

/**
 * Calendar month bounds in Asia/Manila for "YYYY-MM".
 * Returns start/end timestamps (end is exclusive) and a display label.
 */
function report_month_bounds(string $month): ?array {
    if (!report_month_valid($month)) {
        return null;
    }
    try {
        $tz = new DateTimeZone("Asia/Manila");
        $start = new DateTimeImmutable($month . "-01 00:00:00", $tz);
        $end = $start->modify("first day of next month");
        return [
            "month" => $month,
            "start" => $start->format("Y-m-d H:i:s"),
            "end" => $end->format("Y-m-d H:i:s"),
            "start_date" => $start->format("Y-m-d"),
            "end_date" => $end->modify("-1 day")->format("Y-m-d"),
            "label" => $start->format("F Y"),
        ];
    } catch (Throwable $e) {
        return null;
    }
}

function report_shift_month(string $month, int $delta): string {
    if (!report_month_valid($month)) {
        return date("Y-m");
    }
    try {
        $start = new DateTimeImmutable($month . "-01", new DateTimeZone("Asia/Manila"));
        return $start->modify(($delta >= 0 ? "+" : "") . $delta . " month")->format("Y-m");
    } catch (Throwable $e) {
        return $month;
    }
}

/** Full years of age on a given date (YYYY-MM-DD), or null when invalid/future birth. */
function report_age_on(?string $birthdate, string $onDate): ?int {
    $birthdate = trim((string) $birthdate);
    $onDate = trim($onDate);
    if ($birthdate === "" || strpos($birthdate, "0000-00-00") === 0) {
        return null;
    }
    $tz = new DateTimeZone("Asia/Manila");
    $birth = DateTimeImmutable::createFromFormat("!Y-m-d", $birthdate, $tz);
    $on = DateTimeImmutable::createFromFormat("!Y-m-d", $onDate, $tz);
    if (!$birth || !$on) {
        return null;
    }
    if ($birth->format("Y-m-d") !== $birthdate || $on->format("Y-m-d") !== $onDate) {
        return null;
    }
    if ($birth > $on) {
        return null;
    }
    return (int) $birth->diff($on)->y;
}

/** Hours between creation and processing, or null when missing/invalid/negative. */
function report_turnaround_hours(?string $createdAt, ?string $processedAt): ?float {
    $createdAt = trim((string) $createdAt);
    $processedAt = trim((string) $processedAt);
    if ($createdAt === "" || $processedAt === ""
        || strpos($createdAt, "0000-00-00") === 0 || strpos($processedAt, "0000-00-00") === 0) {
        return null;
    }
    try {
        $tz = new DateTimeZone("Asia/Manila");
        $created = new DateTimeImmutable($createdAt, $tz);
        $processed = new DateTimeImmutable($processedAt, $tz);
        $seconds = $processed->getTimestamp() - $created->getTimestamp();
        return $seconds < 0 ? null : round($seconds / 3600, 2);
    } catch (Throwable $e) {
        return null;
    }
}

function report_format_hours(?float $hours): string {
    if ($hours === null) {
        return "—";
    }
    if ($hours < 24) {
        $rounded = round($hours, 1);
        return $rounded . " hour" . ($rounded === 1.0 ? "" : "s");
    }
    $days = round($hours / 24, 1);
    return $days . " day" . ($days === 1.0 ? "" : "s");
}

/** Suppress small breakdown cells (1..threshold-1) to reduce re-identification risk. */
function report_suppressed(int $count, int $threshold = 5): bool {
    return $count > 0 && $count < $threshold;
}

/** Display value for a breakdown count, applying small-cell suppression. */
function report_cell(int $count, int $threshold = 5): string {
    if ($count === 0) {
        return "0";
    }
    if (report_suppressed($count, $threshold)) {
        return "Fewer than " . $threshold . " (suppressed)";
    }
    return (string) $count;
}

/** CSV equivalent of report_cell(); suppressed cells stay non-numeric. */
function report_csv_cell(int $count, int $threshold = 5): string {
    if ($count === 0) {
        return "0";
    }
    if (report_suppressed($count, $threshold)) {
        return "<" . $threshold . " (suppressed)";
    }
    return (string) $count;
}

/** Percentage of a total (0..100, rounded), or null when total is 0 or hidden. */
function report_percent(int $part, int $total, int $decimals = 1, int $threshold = 5): ?float {
    if ($total <= 0 || report_suppressed($part, $threshold)) {
        return null;
    }
    return round(($part / $total) * 100, $decimals);
}

function report_percent_text(?float $percent): string {
    return $percent === null ? "—" : number_format($percent, 1) . "%";
}

function report_source_label(string $source): string {
    if ($source === "walk_in") {
        return "Walk-in / assisted";
    }
    if ($source === "online") {
        return "Online";
    }
    return "Unknown";
}

/** Validate an inclusive YYYY-MM-DD range for the treasurer CSV (max 366 days). */
function report_date_range(string $from, string $to): ?array {
    $tz = new DateTimeZone("Asia/Manila");
    $start = DateTimeImmutable::createFromFormat("!Y-m-d", $from, $tz);
    $end = DateTimeImmutable::createFromFormat("!Y-m-d", $to, $tz);
    if (!$start || !$end
        || $start->format("Y-m-d") !== $from
        || $end->format("Y-m-d") !== $to
        || $start > $end) {
        return null;
    }
    if ($start->diff($end)->days > 366) {
        return null;
    }
    return [
        "from" => $from,
        "to" => $to,
        "start" => $start->format("Y-m-d") . " 00:00:00",
        "end" => $end->modify("+1 day")->format("Y-m-d") . " 00:00:00",
    ];
}
