<?php
// Citizen's Charter processing-time helpers. Works out the target release
// date for a request from the barangay's configured working days and holiday
// closures (settings keys: processing_days_<type>, office_workdays, office_holidays).
// Safe to include without a session or database connection.

require_once __DIR__ . "/schema.php";

function processing_document_types(): array {
    return ["indigency", "clearance", "residency", "business", "good_moral", "jobseeker", "cedula"];
}

function processing_days_for(array $settings, string $docType): int {
    $key = "processing_days_" . $docType;
    if (!in_array($docType, processing_document_types(), true) || !array_key_exists($key, $settings)) {
        return 1;
    }
    return max(0, min(30, (int) $settings[$key]));
}

/** @return array<int,bool> ISO weekday numbers (1 = Monday ... 7 = Sunday). */
function processing_workdays(array $settings): array {
    $out = [];
    foreach (explode(",", (string) ($settings["office_workdays"] ?? "1,2,3,4,5")) as $part) {
        $n = (int) trim($part);
        if ($n >= 1 && $n <= 7) {
            $out[$n] = true;
        }
    }
    if (!$out) {
        $out = [1 => true, 2 => true, 3 => true, 4 => true, 5 => true];
    }
    return $out;
}

/** @return array<string,bool> Dates in YYYY-MM-DD format. */
function processing_holidays(array $settings): array {
    $out = [];
    $lines = preg_split('/\r\n|\r|\n/', (string) ($settings["office_holidays"] ?? "")) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line !== "") {
            $out[$line] = true;
        }
    }
    return $out;
}

/**
 * Target release date (YYYY-MM-DD) for a request created at $createdAt.
 * Adds the configured number of working days, skipping non-working weekdays
 * and holiday closures. Returns "" when the date cannot be parsed.
 */
function processing_target_date(array $settings, string $createdAt, string $docType): string {
    $days = processing_days_for($settings, $docType);
    try {
        $date = new DateTimeImmutable($createdAt, new DateTimeZone("Asia/Manila"));
    } catch (Throwable $e) {
        return "";
    }
    if ($createdAt === "" || $date === false) {
        return "";
    }
    if ($days <= 0) {
        return $date->format("Y-m-d");
    }
    $workdays = processing_workdays($settings);
    $holidays = processing_holidays($settings);
    $added = 0;
    $cursor = $date;
    $guard = 0;
    while ($added < $days && $guard < 400) {
        $cursor = $cursor->modify("+1 day");
        $guard++;
        $dow = (int) $cursor->format("N");
        if (!isset($workdays[$dow])) {
            continue;
        }
        if (isset($holidays[$cursor->format("Y-m-d")])) {
            continue;
        }
        $added++;
    }
    return $cursor->format("Y-m-d");
}

/** Human-friendly date for display, e.g. "Dec 24, 2026". */
function processing_display_date(string $ymd): string {
    if ($ymd === "") {
        return "";
    }
    try {
        $d = new DateTimeImmutable($ymd, new DateTimeZone("Asia/Manila"));
    } catch (Throwable $e) {
        return $ymd;
    }
    return $d->format("M j, Y");
}

/** "within 2 working days" / "sa loob ng 2 araw ng trabaho". */
function processing_days_label(int $days): array {
    if ($days <= 0) {
        return ["same day", "parehong araw"];
    }
    $unitEn = $days === 1 ? "working day" : "working days";
    $unitFil = "araw ng trabaho";
    return ["within " . $days . " " . $unitEn, "sa loob ng " . $days . " " . $unitFil];
}

function processing_is_overdue(array $settings, string $createdAt, string $docType, string $status): bool {
    if (strtolower($status) !== "pending") {
        return false;
    }
    $target = processing_target_date($settings, $createdAt, $docType);
    if ($target === "") {
        return false;
    }
    $today = (new DateTimeImmutable("today", new DateTimeZone("Asia/Manila")))->format("Y-m-d");
    return $today > $target;
}

/**
 * Everything a page needs to show the target release line.
 * Returns ["days" => int, "date" => "YYYY-MM-DD", "display" => "Dec 24, 2026",
 *          "en" => "within 1 working day", "fil" => "sa loob ng 1 araw ng trabaho",
 *          "overdue" => bool].
 */
function processing_target_info(array $settings, string $createdAt, string $docType, string $status = "pending"): array {
    $days = processing_days_for($settings, $docType);
    $date = processing_target_date($settings, $createdAt, $docType);
    $label = processing_days_label($days);
    return [
        "days" => $days,
        "date" => $date,
        "display" => processing_display_date($date),
        "en" => $label[0],
        "fil" => $label[1],
        "overdue" => processing_is_overdue($settings, $createdAt, $docType, $status),
    ];
}
