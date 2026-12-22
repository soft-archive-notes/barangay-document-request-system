<?php
// Tamper-evident audit log chain helpers.
//
// Each hashed log row stores the previous row's entry_hash and its own
// SHA-256 entry_hash over (id, prev_hash, staff_id, username, action,
// request_number, created_at). Legacy rows that predate the migration keep
// empty hashes and are reported as unhashed prefix rows.

require_once __DIR__ . "/schema.php";

function audit_entry_hash(array $entry, string $prevHash): string {
    $payload = [
        "id" => (int) ($entry["id"] ?? 0),
        "prev_hash" => $prevHash,
        "staff_id" => (int) ($entry["staff_id"] ?? 0),
        "username" => (string) ($entry["username"] ?? ""),
        "action" => (string) ($entry["action"] ?? ""),
        "request_number" => (string) ($entry["request_number"] ?? ""),
        "created_at" => (string) ($entry["created_at"] ?? ""),
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return hash("sha256", $json === false ? serialize($payload) : $json);
}

function audit_logs_hashed(PDO $pdo): bool {
    return db_has_column($pdo, "logs", "prev_hash") && db_has_column($pdo, "logs", "entry_hash");
}

function audit_chain_head(PDO $pdo): array {
    $empty = ["id" => 0, "entry_hash" => "", "rows" => 0];
    if (!audit_logs_hashed($pdo)) {
        return $empty;
    }
    try {
        $last = $pdo->query("SELECT id, entry_hash FROM logs ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $rows = (int) $pdo->query("SELECT COUNT(*) FROM logs")->fetchColumn();
        return [
            "id" => $last ? (int) $last["id"] : 0,
            "entry_hash" => $last ? (string) ($last["entry_hash"] ?? "") : "",
            "rows" => $rows,
        ];
    } catch (Throwable $e) {
        error_log("Audit head lookup failed: " . $e->getMessage());
        return $empty;
    }
}

/**
 * Walks the log chain in id order and verifies each entry hash.
 * Legacy rows that predate hashing (empty entry_hash) are only accepted as a
 * prefix before the first hashed row. $anchorHash is the hash of the last log
 * row removed by a retention purge; when the older prefix was trimmed, the
 * first remaining hashed row must link to that anchor.
 *
 * Returns ok, hashed, legacy, broken_id, reason, head_id, head_hash, trimmed.
 */
function audit_chain_verify(PDO $pdo, string $anchorHash = ""): array {
    $out = [
        "ok" => true,
        "hashed" => 0,
        "legacy" => 0,
        "broken_id" => null,
        "reason" => "",
        "head_id" => 0,
        "head_hash" => "",
        "trimmed" => false,
    ];
    if (!audit_logs_hashed($pdo)) {
        $out["ok"] = false;
        $out["reason"] = "Audit hash columns are not applied yet. Run Database Upgrade first.";
        return $out;
    }
    $anchor = trim($anchorHash);
    try {
        $stmt = $pdo->query(
            "SELECT id, staff_id, username, action, request_number, created_at, prev_hash, entry_hash
             FROM logs ORDER BY id ASC"
        );
        $firstHashed = false;
        $expectedPrev = "";
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $id = (int) $row["id"];
            $prev = (string) ($row["prev_hash"] ?? "");
            $hash = (string) ($row["entry_hash"] ?? "");
            if ($hash === "") {
                if ($firstHashed) {
                    $out["ok"] = false;
                    $out["broken_id"] = $id;
                    $out["reason"] = "Unhashed row found after the hash chain started.";
                    return $out;
                }
                $out["legacy"]++;
                continue;
            }
            if (!$firstHashed) {
                $firstHashed = true;
                if ($prev === "") {
                    if ($anchor !== "") {
                        $out["ok"] = false;
                        $out["broken_id"] = $id;
                        $out["reason"] = "First hashed row does not link to the recorded chain anchor.";
                        return $out;
                    }
                } else {
                    if ($anchor === "" || !hash_equals($anchor, $prev)) {
                        $out["ok"] = false;
                        $out["broken_id"] = $id;
                        $out["reason"] = "First hashed row does not link to the recorded chain anchor.";
                        return $out;
                    }
                    $out["trimmed"] = true;
                }
            } elseif (!hash_equals($expectedPrev, $prev)) {
                $out["ok"] = false;
                $out["broken_id"] = $id;
                $out["reason"] = "Previous hash mismatch.";
                return $out;
            }
            $expected = audit_entry_hash($row, $prev);
            if (!hash_equals($expected, $hash)) {
                $out["ok"] = false;
                $out["broken_id"] = $id;
                $out["reason"] = "Entry hash mismatch (row content was changed).";
                return $out;
            }
            $expectedPrev = $hash;
            $out["hashed"]++;
            $out["head_id"] = $id;
            $out["head_hash"] = $hash;
        }
    } catch (Throwable $e) {
        error_log("Audit chain verify failed: " . $e->getMessage());
        $out["ok"] = false;
        $out["reason"] = "Could not read the activity log.";
    }
    return $out;
}
