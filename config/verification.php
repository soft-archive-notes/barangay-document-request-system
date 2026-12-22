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
    try {
        for ($round = 0; $round < 3; $round++) {
            $stmt = $pdo->prepare("SELECT * FROM requests WHERE id = ? AND status = 'approved'");
            $stmt->execute([$requestId]);
            $r = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$r) {
                return null;
            }

            $settings = get_settings($pdo);
            $barangayName = trim((string) ($settings["barangay_name"] ?? ""));
            $defaultCaptain = trim((string) ($settings["captain_name"] ?? "")) ?: "HON. SAMPLE PUNONG BARANGAY";

            $storedSignatory = (string) ($r["captain_signatory"] ?? "");
            $signatory = trim($storedSignatory);
            if ($signatory === "") {
                $signatory = $defaultCaptain;
            }
            $storedCode = (string) ($r["verification_code"] ?? "");
            $code = trim($storedCode);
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
            if (!$codeValid || $forceNewCode) {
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
            if (!$changed && $hashValid) {
                return $r;
            }
            $hash = verification_fingerprint($r, $signatory, $code, $barangayName);

            $update = $pdo->prepare(
                "UPDATE requests
                 SET verification_code = ?, captain_signatory = ?, captain_signature_file = ?, cert_document_hash = ?
                 WHERE id = ? AND status = 'approved'
                   AND COALESCE(verification_code, '') = ?
                   AND captain_signatory = ?
                   AND COALESCE(captain_signature_file, '') = ?"
            );
            $concurrentChange = false;
            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $update->execute([
                        $code, $signatory, $signatureSnapshot, $hash,
                        $requestId, $storedCode, $storedSignatory, $storedSignature,
                    ]);
                    if ($update->rowCount() === 0) {
                        // Another request changed this row between SELECT and
                        // UPDATE; re-read it and use the canonical stored values.
                        $concurrentChange = true;
                        break;
                    }
                    $r["verification_code"] = $code;
                    $r["captain_signatory"] = $signatory;
                    $r["captain_signature_file"] = $signatureSnapshot;
                    $r["cert_document_hash"] = $hash;
                    return $r;
                } catch (PDOException $e) {
                    $isDuplicate = (string) $e->getCode() === "23000";
                    if ($isDuplicate && $attempt < 4) {
                        $code = verification_nonce_code();
                        $hash = verification_fingerprint($r, $signatory, $code, $barangayName);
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
