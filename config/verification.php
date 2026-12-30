<?php

require_once __DIR__ . "/schema.php";
require_once __DIR__ . "/settings.php";
require_once __DIR__ . "/document.php";

function verification_nonce_code(): string {
    return bin2hex(random_bytes(32));
}

function verification_code_is_valid(string $code): bool {
    return (bool) preg_match('/^[a-f0-9]{64}$/', $code);
}

function verification_is_revoked(array $request): bool {
    return trim((string) ($request["verification_revoked_at"] ?? "")) !== "";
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
        return $key;
    } catch (Throwable $e) {
        error_log("Could not save QR signing key: " . $e->getMessage());
        return "";
    }
}

function verification_signature(string $code, string $key): string {
    return hash_hmac("sha256", $code, $key);
}

function verification_signature_ok(string $code, string $signature, string $key): bool {
    if (!verification_code_is_valid($code)
        || !preg_match('/^[a-f0-9]{64}$/', $signature)
        || $key === "") {
        return false;
    }
    return hash_equals(verification_signature($code, $key), $signature);
}

function verification_clean_base_url(string $url): string {
    return rtrim(trim($url), "/");
}

function verification_base_url(array $settings): string {
    $configured = verification_clean_base_url((string) ($settings["app_base_url"] ?? ""));
    $parts = $configured !== "" ? parse_url($configured) : false;
    if ($parts
        && strtolower((string) ($parts["scheme"] ?? "")) === "https"
        && !empty($parts["host"])
        && !isset($parts["user"])
        && !isset($parts["pass"])
        && !isset($parts["query"])
        && !isset($parts["fragment"])) {
        return $configured;
    }

    $host = trim((string) ($_SERVER["HTTP_HOST"] ?? ""));
    if (!preg_match('/^[A-Za-z0-9.-]+(?::\d{1,5})?$/', $host)) {
        $host = "localhost";
    }
    $https = (!empty($_SERVER["HTTPS"]) && strtolower((string) $_SERVER["HTTPS"]) !== "off")
        || ((int) ($_SERVER["SERVER_PORT"] ?? 0) === 443)
        || strtolower(trim(explode(",", (string) ($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? ""))[0])) === "https";
    return ($https ? "https://" : "http://") . $host;
}

function verification_signed_public_url(string $baseUrl, string $code, array $settings): string {
    $baseUrl = verification_clean_base_url($baseUrl);
    $key = verification_hmac_key($settings);
    if ($baseUrl === "" || !verification_code_is_valid($code) || $key === "") {
        return "";
    }
    return $baseUrl . "/verify.php?code=" . rawurlencode($code)
        . "&sig=" . rawurlencode(verification_signature($code, $key));
}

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

function verification_fingerprint(array $request, string $signatory, string $code, string $key): string {
    $payload = [
        "version" => 1,
        "request_number" => trim((string) ($request["request_number"] ?? "")),
        "document_type" => trim((string) ($request["document_type"] ?? "")),
        "first_name" => trim((string) ($request["first_name"] ?? "")),
        "middle_name" => trim((string) ($request["middle_name"] ?? "")),
        "last_name" => trim((string) ($request["last_name"] ?? "")),
        "sex" => trim((string) ($request["sex"] ?? "")),
        "birthdate" => trim((string) ($request["birthdate"] ?? "")),
        "address" => trim((string) ($request["address"] ?? "")),
        "purpose" => trim((string) ($request["purpose"] ?? "")),
        "details" => trim((string) ($request["details"] ?? "")),
        "approved_at" => trim((string) ($request["processed_at"] ?? "")),
        "captain_signatory" => trim($signatory),
        "verification_code" => trim($code),
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return hash_hmac("sha256", $json === false ? serialize($payload) : $json, $key);
}

function verification_fingerprint_short(string $fingerprint): string {
    return strtoupper(substr($fingerprint, 0, 16));
}

function verification_columns_ready(PDO $pdo): bool {
    foreach ([
        "verification_code",
        "captain_signatory",
        "cert_document_hash",
        "verification_revoked_at",
        "verification_revoked_reason",
    ] as $column) {
        if (!db_has_column($pdo, "requests", $column)) {
            return false;
        }
    }
    return true;
}

function verification_ensure_for_request(PDO $pdo, int $requestId): ?array {
    if (!verification_columns_ready($pdo)) {
        return null;
    }

    try {
        $stmt = $pdo->prepare(
            "SELECT * FROM requests WHERE id = ? AND status = 'approved' AND document_type = ? LIMIT 1"
        );
        $stmt->execute([$requestId, clearance_document_type()]);
        $request = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$request) {
            return null;
        }
        if (trim((string) ($request["verification_revoked_at"] ?? "")) !== "") {
            return $request;
        }

        $settings = get_settings($pdo);
        $key = verification_ensure_hmac_key($pdo, $settings);
        if ($key === "") {
            return null;
        }

        $signatory = trim((string) ($request["captain_signatory"] ?? ""));
        if ($signatory === "") {
            $signatory = trim((string) ($settings["captain_name"] ?? "")) ?: "HON. SAMPLE PUNONG BARANGAY";
        }
        $code = trim((string) ($request["verification_code"] ?? ""));
        $storedFingerprint = trim((string) ($request["cert_document_hash"] ?? ""));
        $currentFingerprint = verification_code_is_valid($code)
            ? verification_fingerprint($request, $signatory, $code, $key)
            : "";

        if (trim((string) ($request["captain_signatory"] ?? "")) !== ""
            && $currentFingerprint !== ""
            && hash_equals($storedFingerprint, $currentFingerprint)) {
            return $request;
        }

        $update = $pdo->prepare(
            "UPDATE requests
             SET verification_code = ?, captain_signatory = ?, cert_document_hash = ?
             WHERE id = ? AND status = 'approved' AND document_type = ?"
        );
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = verification_nonce_code();
            $fingerprint = verification_fingerprint($request, $signatory, $code, $key);
            try {
                $update->execute([
                    $code,
                    $signatory,
                    $fingerprint,
                    $requestId,
                    clearance_document_type(),
                ]);
                if ($update->rowCount() > 0) {
                    $request["verification_code"] = $code;
                    $request["captain_signatory"] = $signatory;
                    $request["cert_document_hash"] = $fingerprint;
                    return $request;
                }
                return null;
            } catch (PDOException $e) {
                if ((string) $e->getCode() !== "23000" || $attempt === 4) {
                    error_log("Verification code save failed: " . $e->getMessage());
                    return null;
                }
            }
        }
    } catch (Throwable $e) {
        error_log("Verification preparation failed: " . $e->getMessage());
    }
    return null;
}
