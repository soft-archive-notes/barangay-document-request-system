<?php
// Barangay settings used by the optional settings page and certificate.
// Defaults match the original sample certificate so existing installs keep
// working even before the settings table exists.

require_once __DIR__ . "/schema.php";

function barangay_settings_defaults(): array {
    return [
        "barangay_name" => "Barangay Estefania",
        "city" => "Bacolod City",
        "address_line" => "Barangay Estefania, Bacolod City 6100, Philippines",
        "contact_numbers" => "034 - 433 - 5108; 034 - 707 - 0817",
        "motto" => "ASENSO ESTEFANIA!",
        "captain_name" => "HON. JUAN DELA CRUZ",
        "council_members" => "SAMPLE MEMBER 1\nSAMPLE MEMBER 2\nSAMPLE MEMBER 3\nSAMPLE MEMBER 4\nSAMPLE MEMBER 5\nSAMPLE MEMBER 6\nSAMPLE MEMBER 7",
        "sk_chair_name" => "HON. SAMPLE SK CHAIRMAN",
        "secretary_name" => "SAMPLE SECRETARY",
        "treasurer_name" => "SAMPLE TREASURER",
        "watermark_enabled" => "1",
        // Official HTTPS address used in certificate QR codes. Empty means
        // "use the current request domain" until an admin sets it.
        "app_base_url" => "",
        // Randomly named captain signature image under staff/signatures/.
        "captain_signature_file" => "",
    ];
}

function settings_table(PDO $pdo): void {
    static $ready = false;
    if ($ready) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS barangay_settings (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            setting_key VARCHAR(60) NOT NULL,
            setting_value TEXT NOT NULL,
            updated_by VARCHAR(50) NOT NULL DEFAULT '',
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_settings_key (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $ready = true;
}

function setting_lines(string $text): array {
    $parts = preg_split('/\r\n|\r|\n/', $text) ?: [];
    $lines = [];
    foreach ($parts as $line) {
        $line = trim((string) $line);
        if ($line !== "") {
            $lines[] = $line;
        }
    }
    return array_values($lines);
}

function settings_validate_input(array $input): array {
    $clean = [];
    $errors = [];

    $textRules = [
        "barangay_name" => [true, 120, "Barangay name"],
        "city" => [true, 100, "City"],
        "address_line" => [true, 200, "Address line"],
        "contact_numbers" => [false, 150, "Contact numbers"],
        "motto" => [false, 80, "Motto"],
        "captain_name" => [true, 100, "Punong Barangay name"],
        "sk_chair_name" => [false, 100, "SK Chairman name"],
        "secretary_name" => [false, 100, "Barangay Secretary name"],
        "treasurer_name" => [false, 100, "Barangay Treasurer name"],
    ];
    foreach ($textRules as $key => [$required, $max, $label]) {
        $value = trim((string) ($input[$key] ?? ""));
        if ($required && $value === "") {
            $errors[] = $label . " is required.";
        } elseif (mb_strlen($value) > $max) {
            $errors[] = $label . " must be " . $max . " characters or fewer.";
        }
        $clean[$key] = $value;
    }

    $baseUrl = trim((string) ($input["app_base_url"] ?? ""));
    if ($baseUrl !== "") {
        $parts = filter_var($baseUrl, FILTER_VALIDATE_URL) ? parse_url($baseUrl) : false;
        if (mb_strlen($baseUrl) > 200) {
            $errors[] = "Official site URL must be 200 characters or fewer.";
        } elseif (!$parts || empty($parts["host"])
            || !preg_match('#^https://#i', $baseUrl)
            || isset($parts["user"]) || isset($parts["pass"])
            || isset($parts["query"]) || isset($parts["fragment"])) {
            $errors[] = "Official site URL must be a valid https:// address (for example https://your-site.example).";
        } else {
            $baseUrl = rtrim($baseUrl, "/");
        }
    }
    $clean["app_base_url"] = $baseUrl;

    $membersRaw = str_replace(["\r\n", "\r"], "\n", (string) ($input["council_members"] ?? ""));
    $members = setting_lines($membersRaw);
    if (count($members) > 20) {
        $errors[] = "Council members: enter at most 20 names (one per line).";
    }
    foreach ($members as $member) {
        if (mb_strlen($member) > 100) {
            $errors[] = "Each council member name must be 100 characters or fewer.";
            break;
        }
    }
    $clean["council_members"] = implode("\n", array_slice($members, 0, 20));
    if (mb_strlen($clean["council_members"]) > 2000) {
        $errors[] = "Council members list is too long.";
    }

    $watermark = ((string) ($input["watermark_enabled"] ?? "0")) === "1" ? "1" : "0";
    if ($watermark === "0" && empty($input["confirm_watermark"])) {
        $errors[] = "Confirm that the barangay has authorized disabling the SAMPLE - NOT VALID watermark.";
        $watermark = "1";
    }
    $clean["watermark_enabled"] = $watermark;

    return [$clean, $errors];
}

function get_settings(PDO $pdo): array {
    $settings = barangay_settings_defaults();
    try {
        settings_table($pdo);
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM barangay_settings");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (string) ($row["setting_key"] ?? "");
            if (array_key_exists($key, $settings)) {
                $settings[$key] = (string) ($row["setting_value"] ?? "");
            }
        }
        $settings["watermark_enabled"] = $settings["watermark_enabled"] === "1" ? "1" : "0";
    } catch (Throwable $e) {
        error_log("Settings load failed: " . $e->getMessage());
    }
    return $settings;
}

function save_settings(PDO $pdo, array $clean, string $actor): void {
    settings_table($pdo);
    $defaults = barangay_settings_defaults();
    $actor = mb_substr(trim($actor), 0, 50);
    $stmt = $pdo->prepare(
        "INSERT INTO barangay_settings (setting_key, setting_value, updated_by)
         VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)"
    );
    $pdo->beginTransaction();
    try {
        foreach ($defaults as $key => $_) {
            if (array_key_exists($key, $clean)) {
                $stmt->execute([$key, (string) $clean[$key], $actor]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
