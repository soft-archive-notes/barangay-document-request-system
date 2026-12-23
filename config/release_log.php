<?php
// Pure date helpers for the printable daily release log.

function release_log_date_valid(string $date): bool {
    if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $date)) {
        return false;
    }
    $parsed = DateTimeImmutable::createFromFormat("!Y-m-d", $date, new DateTimeZone("Asia/Manila"));
    return $parsed !== false && $parsed->format("Y-m-d") === $date;
}

/**
 * Start/end bounds in Asia/Manila for one day ("YYYY-MM-DD").
 * End is exclusive (next day 00:00:00). Returns null for invalid dates.
 */
function release_log_day_bounds(string $date): ?array {
    if (!release_log_date_valid($date)) {
        return null;
    }
    try {
        $tz = new DateTimeZone("Asia/Manila");
        $start = new DateTimeImmutable($date . " 00:00:00", $tz);
        $end = $start->modify("+1 day");
        return [
            "date" => $date,
            "start" => $start->format("Y-m-d H:i:s"),
            "end" => $end->format("Y-m-d H:i:s"),
            "label" => $start->format("F j, Y"),
            "weekday" => $start->format("l"),
        ];
    } catch (Throwable $e) {
        return null;
    }
}

function release_log_shift_date(string $date, int $delta): string {
    if (!release_log_date_valid($date)) {
        $date = date("Y-m-d");
    }
    try {
        $d = new DateTimeImmutable($date, new DateTimeZone("Asia/Manila"));
        return $d->modify(($delta >= 0 ? "+" : "") . $delta . " day")->format("Y-m-d");
    } catch (Throwable $e) {
        return $date;
    }
}
