<?php
// White-label profile export/import helpers.
// A profile contains only public barangay configuration: no HMAC key, audit
// anchor, signature filename, backup timestamp, staff accounts, resident data,
// activity logs, or server files. Safe to include without a database.

require_once __DIR__ . "/settings.php";

function profile_internal_keys(): array {
    return [
        "verification_hmac_key",
        "audit_chain_anchor",
        "captain_signature_file",
        "last_backup_at",
    ];
}

/** Settings keys that may be exported and imported in a profile JSON. */
function profile_export_keys(): array {
    $keys = array_keys(barangay_settings_defaults());
    return array_values(array_filter(
        $keys,
        static fn(string $key): bool => !in_array($key, profile_internal_keys(), true)
    ));
}

function profile_export_data(array $settings, string $generatedAt = ""): array {
    $exported = [];
    foreach (profile_export_keys() as $key) {
        $exported[$key] = (string) ($settings[$key] ?? "");
    }
    if ($generatedAt === "") {
        $generatedAt = date("c");
    }
    return [
        "format" => "barangay-portal-profile",
        "version" => 1,
        "generated_at" => $generatedAt,
        "settings" => $exported,
    ];
}

function profile_export_json(array $settings, string $generatedAt = ""): string {
    $json = json_encode(
        profile_export_data($settings, $generatedAt),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    return $json === false ? "{}" : $json . "\n";
}

/**
 * Parse + check the envelope of an imported profile JSON.
 * Returns [array<string,string>|null, array<int,string>] — settings map, errors.
 */
function profile_import_parse(string $json): array {
    $errors = [];
    if (strlen($json) > 100 * 1024) {
        return [null, ["Profile file is too large (maximum 100 KB)."]];
    }
    if (trim($json) === "") {
        return [null, ["Choose a profile JSON file or paste profile JSON to import."]];
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return [null, ["The profile file is not valid JSON."]];
    }
    if (($data["format"] ?? "") !== "barangay-portal-profile") {
        $errors[] = "This file is not a barangay portal profile export.";
    }
    $version = (int) ($data["version"] ?? 0);
    if ($version !== 1) {
        $errors[] = "Unsupported profile version. Export a profile from this version of the portal.";
    }
    if (!isset($data["settings"]) || !is_array($data["settings"])) {
        $errors[] = "The profile file is missing its settings section.";
    }
    if ($errors) {
        return [null, $errors];
    }
    $settings = [];
    foreach (profile_export_keys() as $key) {
        if (!array_key_exists($key, $data["settings"])) {
            continue;
        }
        $value = $data["settings"][$key];
        if (is_array($value) || is_object($value)) {
            $errors[] = "Setting " . $key . " has an invalid value.";
            continue;
        }
        $settings[$key] = (string) $value;
    }
    if ($errors) {
        return [null, $errors];
    }
    return [$settings, []];
}

/**
 * Validate a profile JSON string through the same rules as the settings form.
 * Returns [array $cleanSettings, array $errors]; internal settings are omitted
 * so importing never overwrites the HMAC key, audit anchor, signature snapshot,
 * or backend timestamps.
 */
function profile_import_validate(string $json): array {
    [$profile, $errors] = profile_import_parse($json);
    if ($profile === null) {
        return [[], $errors];
    }
    $input = array_merge(barangay_settings_defaults(), $profile);
    if (($input["watermark_enabled"] ?? "1") === "0") {
        // Profiles exported by an authorized live barangay may disable the
        // sample watermark; the import UI warns the admin to verify it.
        $input["confirm_watermark"] = "1";
    }
    [$clean, $validationErrors] = settings_validate_input($input);
    $errors = array_merge($errors, $validationErrors);
    foreach (profile_internal_keys() as $key) {
        unset($clean[$key]);
    }
    if ($errors) {
        return [[], $errors];
    }
    return [$clean, []];
}
