<?php
// Database backup helpers and pure status helpers used by staff/backup.php.
// The dump streams SQL directly to the response; nothing is written under
// htdocs or to a temporary file on the server.

function backup_quote_identifier(string $name): string {
    return "`" . str_replace("`", "``", $name) . "`";
}

/** Escape a string value as a MySQL/MariaDB SQL literal. */
function backup_sql_string(string $value): string {
    return "'" . str_replace(
        ["\\", "\0", "\n", "\r", "'", "\x1a"],
        ["\\\\", "\\0", "\\n", "\\r", "\\'", "\\Z"],
        $value
    ) . "'";
}

function backup_sql_literal($value): string {
    if ($value === null) {
        return "NULL";
    }
    if (is_bool($value)) {
        return $value ? "1" : "0";
    }
    return backup_sql_string((string) $value);
}

/** Tables in the connected database (base tables only). */
function backup_table_names(PDO $pdo): array {
    $tables = [];
    try {
        $stmt = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
        foreach ($stmt->fetchAll(PDO::FETCH_NUM) as $row) {
            $name = (string) ($row[0] ?? "");
            if ($name !== "") {
                $tables[] = $name;
            }
        }
    } catch (Throwable $e) {
        error_log("Backup table listing failed: " . $e->getMessage());
    }
    sort($tables);
    return $tables;
}

/**
 * Read table names + CREATE TABLE statements before headers are sent so a
 * schema read failure can still show an error page instead of a broken file.
 * Returns list of ["name" => string, "create" => string].
 */
function backup_prepare(PDO $pdo): array {
    $out = [];
    foreach (backup_table_names($pdo) as $table) {
        $stmt = $pdo->query("SHOW CREATE TABLE " . backup_quote_identifier($table));
        $row = $stmt ? $stmt->fetch(PDO::FETCH_NUM) : false;
        if (!$row || empty($row[1])) {
            throw new RuntimeException("Could not read the schema for table " . $table . ".");
        }
        $out[] = ["name" => $table, "create" => (string) $row[1]];
    }
    return $out;
}

function backup_insert_statement(string $table, array $columns, array $valueRows): string {
    $cols = array_map("backup_quote_identifier", $columns);
    return "INSERT INTO " . backup_quote_identifier($table)
        . " (" . implode(", ", $cols) . ") VALUES\n  "
        . implode(",\n  ", $valueRows) . ";\n";
}

/**
 * Stream one table's rows as batched INSERT statements through $write.
 * Returns the row count. Uses the first row's keys as the column list.
 */
function backup_dump_rows(PDO $pdo, string $table, callable $write): int {
    $select = $pdo->query("SELECT * FROM " . backup_quote_identifier($table));
    if (!$select) {
        return 0;
    }
    $columns = null;
    $batch = [];
    $rows = 0;
    while ($row = $select->fetch(PDO::FETCH_ASSOC)) {
        if ($columns === null) {
            $columns = array_keys($row);
        }
        $values = [];
        foreach ($columns as $column) {
            $values[] = backup_sql_literal($row[$column] ?? null);
        }
        $batch[] = "(" . implode(", ", $values) . ")";
        $rows++;
        if (count($batch) >= 50) {
            $write(backup_insert_statement($table, $columns, $batch));
            $batch = [];
        }
    }
    if ($batch && $columns !== null) {
        $write(backup_insert_statement($table, $columns, $batch));
    }
    return $rows;
}

/** Whole days since the last backup timestamp, or null if never recorded. */
function backup_age_days(?string $stamp, ?string $now = null): ?int {
    $stamp = trim((string) $stamp);
    if ($stamp === "") {
        return null;
    }
    try {
        $tz = new DateTimeZone("Asia/Manila");
        $last = new DateTimeImmutable($stamp, $tz);
        $current = $now !== null && trim($now) !== ""
            ? new DateTimeImmutable(trim($now), $tz)
            : new DateTimeImmutable("now", $tz);
        $seconds = $current->getTimestamp() - $last->getTimestamp();
        return (int) floor(max(0, $seconds) / 86400);
    } catch (Throwable $e) {
        return null;
    }
}

/** Status line data for the backup page's weekly reminder. */
function backup_status(?string $stamp, ?string $now = null): array {
    $stamp = trim((string) $stamp);
    $age = backup_age_days($stamp, $now);
    if ($age === null) {
        return [
            "last" => $stamp,
            "age_days" => null,
            "due" => true,
            "label" => "No backup recorded yet",
        ];
    }
    $label = $age === 0 ? "Today" : ($age === 1 ? "1 day ago" : $age . " days ago");
    return [
        "last" => $stamp,
        "age_days" => $age,
        "due" => $age > 7,
        "label" => $label,
    ];
}
