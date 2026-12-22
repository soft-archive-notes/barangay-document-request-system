<?php
// Small schema-inspection helpers so new code can run safely even if a
// database migration has not been applied yet (rolling deployment safety).

function db_table_columns(PDO $pdo, string $table): array {
    static $cache = [];
    $allowed = [
        "staff" => true,
        "requests" => true,
        "office_status" => true,
        "logs" => true,
        "rate_limits" => true,
        "barangay_settings" => true,
        "certificate_edits" => true,
        "verification_tombstones" => true,
    ];
    if (!isset($allowed[$table])) {
        return [];
    }
    if (array_key_exists($table, $cache)) {
        return $cache[$table];
    }
    $columns = [];
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `" . $table . "`");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($row["Field"])) {
                $columns[] = (string) $row["Field"];
            }
        }
    } catch (Throwable $e) {
        error_log("Schema inspection failed for " . $table . ": " . $e->getMessage());
    }
    $cache[$table] = $columns;
    return $columns;
}

function db_has_column(PDO $pdo, string $table, string $column): bool {
    return in_array($column, db_table_columns($pdo, $table), true);
}
