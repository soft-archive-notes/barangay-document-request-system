<?php
// Digital-first certificate verification helpers.
// Pure helpers (codes, fingerprint, URLs, signature file names) plus a small
// persistence helper that snapshots the signatory and issues a verification
// code for approved requests. Safe to include on older schemas: persistence
// is skipped until the migration has been applied.

require_once __DIR__ . "/schema.php";
require_once __DIR__ . "/settings.php";

function verification_nonce_code(): string {
    return bin2hex(random_bytes(32));
}

function verification_code_is_valid(string $code): bool {
    return (bool) preg_match('/^[a-f0-9]{64}$/', $code);
}

function verification_hmac_key(array $settings): string {
    $key = strtolower(trim((string) ($settings["verification_hmac_key"] ?? "")));
    return preg_match('/^[a-f0-9]{64}$/', $key) ? $key : "";
}

function verification_ensure_hmac_key(PDO $pdo, array $settings): string {
    $key = verification_hmac_key($settings);
    if ($key !== "") {
        return $key;
    }
    $key = bin2hex(random_bytes(32));
    try {
        save_settings($pdo, ["verification_hmac_key" => $key], "system");
    } catch (Throwable $e) {
        error_log("Could not save QR signing key: " . $e->getMessage());
    }
    return $key;
}

function verification_signature(string $code, string $key): string {
    return hash_hmac("sha256", $code, $key);
}

/** Legacy unsigned QR links stay valid; a supplied signature must match. */
function verification_signature_ok(string $code, string $sig, string $key): bool {
    $sig = strtolower(trim($sig));
    if ($sig === "") {
        return true;
    }
    if ($key === "" || !verification_code_is_valid($code)) {
        return false;
    }
    return hash_equals(verification_signature($code, $key), $sig);
}

function verification_signed_public_url(string $baseUrl, string $code, array $settings): string {
    $url = verification_public_url($baseUrl, $code);
    $key = verification_hmac_key($settings);
    if ($key !== "") {
        $url .= "&sig=" . rawurlencode(verification_signature($code, $key));
    }
    return $url;
}

/** Public masked holder name, e.g. "J. Dela Cruz". */
function verification_mask_name(string $first, string $last): string {
    $first = trim($first);
    $last = trim($last);
    if ($first === "" && $last === "") {
        return "";
    }
    if ($first === "") {
        return $last;
    }
    $initial = mb_strtoupper(mb_substr($first, 0, 1, "UTF-8"), "UTF-8");
    return $last !== "" ? $initial . ". " . $last : $initial . ".";
}

/** Expiry date (YYYY-MM-DD) from issue timestamp + validity days; 0 = never. */
function verification_expiry_date(string $issuedAt, int $validDays): ?string {
    $issuedAt = trim($issuedAt);
    if ($validDays <= 0 || $issuedAt === "" || strpos($issuedAt, "0000-00-00") === 0) {
        return null;
    }
    try {
        $issued = new DateTimeImmutable($issuedAt, new DateTimeZone("Asia/Manila"));
    } catch (Throwable $e) {
        return null;
    }
    return $issued->modify("+" . min(3650, $validDays) . " days")->format("Y-m-d");
}

function verification_status_from_row(array $row, bool $replaced = false, ?string $today = null): string {
    if ($replaced || !empty($row["_replaced"])) {
        return "replaced";
    }
    if (trim((string) ($row["verification_revoked_at"] ?? "")) !== "") {
        return "revoked";
    }
    $expires = trim((string) ($row["verification_expires_at"] ?? ""));
    if ($expires !== "" && strpos($expires, "0000-00-00") !== 0) {
        try {
            $expiry = new DateTimeImmutable($expires, new DateTimeZone("Asia/Manila"));
            $todayDate = new DateTimeImmutable($today ?? "today", new DateTimeZone("Asia/Manila"));
            if ($todayDate->format("Y-m-d") > $expiry->format("Y-m-d")) {
                return "expired";
            }
        } catch (Throwable $e) {
            // Unparseable date: fail closed by treating it as not expired.
        }
    }
    return "valid";
}

function verification_columns_extended(PDO $pdo): bool {
    return db_has_column($pdo, "requests", "verification_expires_at")
        && db_has_column($pdo, "requests", "verification_revoked_at")
        && db_has_column($pdo, "requests", "verification_revoked_reason");
}

function verification_tombstones_ready(PDO $pdo): bool {
    return db_table_columns($pdo, "verification_tombstones") !== [];
}

function verification_tombstone_sync(PDO $pdo, array $row, string $status = "valid"): void {
    if (!verification_tombstones_ready($pdo)) {
        return;
    }
    $code = trim((string) ($row["verification_code"] ?? ""));
    if (!verification_code_is_valid($code)) {
        return;
    }
    $issued = trim((string) ($row["processed_at"] ?? ""));
    if ($issued === "" || strpos($issued, "0000-00-00") === 0) {
        $issued = trim((string) ($row["created_at"] ?? ""));
    }
    $issuedAt = ($issued !== "" && strpos($issued, "0000-00-00") !== 0) ? $issued : null;
    $expires = trim((string) ($row["verification_expires_at"] ?? ""));
    $expiresAt = $expires !== "" ? $expires : null;
    $revokedAt = trim((string) ($row["verification_revoked_at"] ?? ""));
    $revokedAt = $revokedAt !== "" ? $revokedAt : null;
    $reason = mb_substr(trim((string) ($row["verification_revoked_reason"] ?? "")), 0, 255);
    if (!in_array($status, ["valid", "expired", "revoked", "replaced"], true)) {
        $status = "valid";
    }
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO verification_tombstones
                (code, request_number, document_type, issued_at, expires_at, masked_name, status, revoked_at, revoked_reason)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                request_number = VALUES(request_number),
                document_type = VALUES(document_type),
                issued_at = VALUES(issued_at),
                expires_at = VALUES(expires_at),
                masked_name = VALUES(masked_name),
                status = IF(status = 'revoked', 'revoked', IF(status = 'replaced', 'replaced', VALUES(status)))"
        );
        $stmt->execute([
            $code,
            mb_substr((string) ($row["request_number"] ?? ""), 0, 32),
            mb_substr((string) ($row["document_type"] ?? ""), 0, 30),
            $issuedAt,
            $expiresAt,
            mb_substr(verification_mask_name((string) ($row["first_name"] ?? ""), (string) ($row["last_name"] ?? "")), 0, 120),
            $status,
            $revokedAt,
            $reason,
        ]);
    } catch (Throwable $e) {
        error_log("Verification tombstone sync failed: " . $e->getMessage());
    }
}

function verification_tombstone_mark(PDO $pdo, string $code, string $status, string $reason = "", array $row = []): void {
    if (!verification_tombstones_ready($pdo) || !verification_code_is_valid($code)) {
        return;
    }
    if (!in_array($status, ["expired", "revoked", "replaced", "valid"], true)) {
        $status = "revoked";
    }
    $now = date("Y-m-d H:i:s");
    $reason = mb_substr(trim($reason), 0, 255);
    try {
        $existing = $pdo->prepare("SELECT id, status FROM verification_tombstones WHERE code = ? LIMIT 1");
        $existing->execute([$code]);
        $current = $existing->fetch(PDO::FETCH_ASSOC);
        if ($current) {
            // Revocation is terminal: a later "replaced" sync must not erase it.
            if ((string) $current["status"] === "revoked" && $status !== "revoked") {
                return;
            }
            $stmt = $pdo->prepare(
                "UPDATE verification_tombstones SET status = ?, revoked_at = ?, revoked_reason = ?, updated_at = NOW() WHERE code = ?"
            );
            $stmt->execute([$status, $status === "revoked" || $status === "replaced" ? $now : null, $reason, $code]);
            return;
        }
        if ($row) {
            $row["verification_code"] = $code;
            verification_tombstone_sync($pdo, $row, $status);
            $stmt = $pdo->prepare(
                "UPDATE verification_tombstones SET revoked_at = ?, revoked_reason = ? WHERE code = ?"
            );
            $stmt->execute([$status === "revoked" || $status === "replaced" ? $now : null, $reason, $code]);
            return;
        }
        $stmt = $pdo->prepare(
            "INSERT INTO verification_tombstones (code, status, revoked_at, revoked_reason)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$code, $status, $status === "revoked" || $status === "replaced" ? $now : null, $reason]);
    } catch (Throwable $e) {
        error_log("Verification tombstone mark failed: " . $e->getMessage());
    }
}

function verification_fingerprint(
    array $r,
    string $captainSignatory,
    string $verificationCode,
    string $barangayName
): string {
    $value = static function (string $key) use ($r): string {
        return trim((string) ($r[$key] ?? ""));
    };
    $birthdate = $value("birthdate");
    if ($birthdate === "0000-00-00") {
        $birthdate = "";
    }
    $payload = [
        "version" => 1,
        "request_number" => $value("request_number"),
        "document_type" => $value("document_type"),
        "first_name" => $value("first_name"),
        "middle_name" => $value("middle_name"),
        "last_name" => $value("last_name"),
        "sex" => $value("sex"),
        "birthdate" => $birthdate,
        "address" => $value("address"),
        "purpose" => $value("purpose"),
        "details" => $value("details"),
        "approved_at" => $value("processed_at"),
        "captain_signatory" => trim($captainSignatory),
        "verification_code" => trim($verificationCode),
        "barangay_name" => trim($barangayName),
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return hash("sha256", $json === false ? serialize($payload) : $json);
}

function verification_fingerprint_short(string $hash): string {
    return strtoupper(substr($hash, 0, 16));
}

function verification_clean_base_url(string $url): string {
    return rtrim(trim($url), "/");
}

function verification_request_scheme(): string {
    $https = (!empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off")
        || ((int) ($_SERVER["SERVER_PORT"] ?? 0) === 443)
        || strtolower(trim(explode(",", (string) ($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? ""))[0])) === "https";
    return $https ? "https" : "http";
}

function verification_base_url(array $settings): string {
    $configured = verification_clean_base_url((string) ($settings["app_base_url"] ?? ""));
    if ($configured !== "" && filter_var($configured, FILTER_VALIDATE_URL)) {
        return $configured;
    }
    $host = trim((string) ($_SERVER["HTTP_HOST"] ?? ""));
    if (!preg_match('/^[A-Za-z0-9.-]+(?::\d{1,5})?$/', $host)) {
        $host = "localhost";
    }
    return (verification_request_scheme() === "https" ? "https://" : "http://") . $host;
}

function verification_public_url(string $baseUrl, string $code): string {
    return verification_clean_base_url($baseUrl) . "/verify.php?code=" . rawurlencode($code);
}

function verification_document_titles(): array {
    return [
        "indigency" => "Certificate of Indigency",
        "clearance" => "Barangay Clearance",
        "residency" => "Certificate of Residency",
        "business" => "Barangay Business Clearance",
        "good_moral" => "Certificate of Good Moral Character",
        "jobseeker" => "First-Time Jobseeker Certification",
        "cedula" => "Certification for Cedula",
    ];
}

function verification_document_title(string $type): string {
    $titles = verification_document_titles();
    return $titles[$type] ?? "Barangay Document";
}

function verification_signature_file_valid(string $name): string {
    return preg_match('/^captain-[a-f0-9]{16}\.(png|jpg|webp)$/', $name) ? $name : "";
}

function verification_signatures_dir(): string {
    return __DIR__ . "/../staff/signatures";
}

function verification_signature_url_from_name(string $name): string {
    $name = verification_signature_file_valid(trim($name));
    if ($name === "") {
        return "";
    }
    $path = verification_signatures_dir() . "/" . $name;
    return is_file($path) ? "signatures/" . $name : "";
}

function verification_signature_url(array $settings): string {
    return verification_signature_url_from_name((string) ($settings["captain_signature_file"] ?? ""));
}

function verification_columns_ready(PDO $pdo): bool {
    return db_has_column($pdo, "requests", "verification_code")
        && db_has_column($pdo, "requests", "captain_signatory")
        && db_has_column($pdo, "requests", "captain_signature_file")
        && db_has_column($pdo, "requests", "cert_document_hash");
}

/**
 * Whether an issued certificate snapshot still points at this signature file.
 * Keeps old signature images available for already-issued certificates when
 * the admin replaces or removes the current one. Fails closed (returns true)
 * if the lookup errors, so a referenced file is not deleted accidentally.
 */
function verification_signature_in_use(PDO $pdo, string $name): bool {
    $name = verification_signature_file_valid(trim($name));
    if ($name === "" || !db_has_column($pdo, "requests", "captain_signature_file")) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SELECT 1 FROM requests WHERE captain_signature_file = ? LIMIT 1");
        $stmt->execute([$name]);
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("Signature reference check failed: " . $e->getMessage());
        return true;
    }
}

/**
 * Ensures an approved request has a verification code, a snapshot of the
 * captain signatory, and a document fingerprint. Returns the updated row, or
 * null when the request is not approved, the schema is not migrated, or the
 * database write failed. Never generates anything for pending/rejected rows.
 *
 * Pass $forceNewCode = true after correcting an approved certificate so the
 * previous QR code is invalidated and recorded as replaced.
 */
function verification_ensure_for_request(PDO $pdo, int $requestId, bool $forceNewCode = false): ?array {
    if (!verification_columns_ready($pdo)) {
        return null;
    }
    $extended = verification_columns_extended($pdo);
    $tombstones = verification_tombstones_ready($pdo);
    try {
        for ($round = 0; $round < 3; $round++) {
            $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'approved'");
            $stmt->execute([$requestId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r) {
                return null;
            }

            $settings = get_settings($pdo);
            $hmacKey = verification_ensure_hmac_key($pdo, $settings);
            if ($hmacKey !== "") {
                $settings["verification_hmac_key"] = $hmacKey;
            }
            $barangayName = trim((string) ($settings["barangay_name"] ?? ""));
            $defaultCaptain = trim((string) ($settings["captain_name"] ?? "")) ?: "HON. SAMPLE PUNONG BARANGAY";

            $storedSignatory = (string) ($r["captain_signatory"] ?? "");
            $signatory = trim($storedSignatory);
            if ($signatory === "") {
                $signatory = $defaultCaptain;
            }
            $storedCode = trim((string) ($r["verification_code"] ?? ""));
            $code = $storedCode;
            $storedHash = trim((string) ($r["cert_document_hash"] ?? ""));
            $codeValid = verification_code_is_valid($code);
            $hashValid = (bool) preg_match('/^[a-f0-9]{64}$/', $storedHash);

            $storedSignature = (string) ($r["captain_signature_file"] ?? "");
            $signatureSnapshot = verification_signature_file_valid($storedSignature);

            // Detect a stale fingerprint: if the stored hash no longer matches
            // the current request data + signatory + code, the certificate was
            // edited and the verification fields must be re-issued.
            $currentHash = verification_fingerprint($r, $signatory, $code, $barangayName);
            $storedHash = trim((string) ($r["cert_document_hash"] ?? ""));
            $hashStale = ($hashValid && $currentHash !== $storedHash);

            $changed = $signatory !== $storedSignatory || $code !== $storedCode || $hashStale || $forceNewCode;
            $codeRegenerated = !$codeValid || $forceNewCode;
            if ($codeRegenerated) {
                $code = verification_nonce_code();
                $changed = true;
            }
            if (!$codeValid || !$hashValid || $hashStale || $forceNewCode) {
                // First issuance or re-issuance after an edit: snapshot the
                // signature file currently configured for the captain too,
                // so a later replacement cannot put a different signature above
                // this certificate's snapshotted signatory.
                $signatureSnapshot = verification_signature_file_valid(
                    (string) ($settings["captain_signature_file"] ?? "")
                );
            }
            if ($signatureSnapshot !== $storedSignature) {
                $changed = true;
            }

            // QR validity window is fixed when a code is first issued or
            // re-issued; old certificates keep the expiry they were given.
            $storedExpiry = trim((string) ($r["verification_expires_at"] ?? ""));
            $expiry = $storedExpiry !== "" ? $storedExpiry : null;
            if ($extended && $codeRegenerated) {
                $issuedAt = trim((string) ($r["processed_at"] ?? ""));
                if ($issuedAt === "" || strpos($issuedAt, "0000-00-00") === 0) {
                    $issuedAt = trim((string) ($r["created_at"] ?? ""));
                }
                if ($issuedAt === "" || strpos($issuedAt, "0000-00-00") === 0) {
                    $issuedAt = date("Y-m-d H:i:s");
                }
                $expiry = verification_expiry_date($issuedAt, (int) ($settings["verification_valid_days"] ?? 0));
                if (($expiry ?? "") !== $storedExpiry) {
                    $changed = true;
                }
            }

            if (!$changed && $hashValid) {
                return $r;
            }
            $hash = verification_fingerprint($r, $signatory, $code, $barangayName);

            $setSql = "verification_code = ?, captain_signatory = ?, captain_signature_file = ?, cert_document_hash = ?";
            $params = [$code, $signatory, $signatureSnapshot, $hash];
            if ($extended) {
                $setSql .= ", verification_expires_at = ?";
                $params[] = $expiry;
                if ($codeRegenerated) {
                    $setSql .= ", verification_revoked_at = NULL, verification_revoked_reason = ''";
                }
            }
            $update = $pdo->prepare(
                "UPDATE requests SET " . $setSql . "
                 WHERE id = ? AND status = 'approved'
                   AND COALESCE(verification_code, '') = ?
                   AND captain_signatory = ?
                   AND COALESCE(captain_signature_file, '') = ?"
            );
            $concurrentChange = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $update->execute(array_merge($params, [
                        $requestId, $storedCode, $storedSignatory, $storedSignature,
                    ]));
                    if ($update->rowCount() === 0) {
                        // Another request changed this row between SELECT and
                        // UPDATE; re-read it and use the canonical stored values.
                        $concurrentChange = true;
                        break;
                    }
                    if ($tombstones && $codeRegenerated && verification_code_is_valid($storedCode)) {
                        verification_tombstone_mark($pdo, $storedCode, "replaced", "Replaced by certificate correction", $r);
                    }
                    $r["verification_code"] = $code;
                    $r["captain_signatory"] = $signatory;
                    $r["captain_signature_file"] = $signatureSnapshot;
                    $r["cert_document_hash"] = $hash;
                    if ($extended) {
                        $r["verification_expires_at"] = $expiry;
                        if ($codeRegenerated) {
                            $r["verification_revoked_at"] = null;
                            $r["verification_revoked_reason"] = "";
                        }
                    }
                    if ($tombstones) {
                        verification_tombstone_sync($pdo, $r, "valid");
                    }
                    return $r;
                } catch (PDOException $e) {
                    $isDuplicate = (string) $e->getCode() === "23000";
                    if ($isDuplicate && $attempt < 4) {
                        $code = verification_nonce_code();
                        $hash = verification_fingerprint($r, $signatory, $code, $barangayName);
                        $params[0] = $code;
                        $params[3] = $hash;
                        continue;
                    }
                    error_log("Verification code save failed: " . $e->getMessage());
                    return null;
                }
            }
            if (!$concurrentChange) {
                return null;
            }
        }
        return null;
    } catch (Throwable $e) {
        error_log("Verification preparation failed: " . $e->getMessage());
        return null;
    }
}
