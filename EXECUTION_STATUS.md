# Execution Status — Barangay Document Request System

## DONE
- [x] Stay on `kilo-work` branch (confirmed via `git branch --show-current`)
- [x] Re-run baseline checks: `php tests/unit.php` — all checks passed
- [x] PHP lint (`php -l`): no syntax errors across all PHP files
- [x] Updated HANDOFF.md (migration step marked as blocked)
- [x] Committed HANDOFF.md changes (`473a8bf`)

## NOT DONE (blocked — needs you)
- [ ] Apply the `certificate_edits` migration on the live/staging InfinityFree database

## INSTRUCTIONS FOR YOU

### Prerequisites
1. Back up the live database first (InfinityFree/phpMyAdmin → export database to a safe location outside `htdocs`).
2. Confirm which of the `docs/MIGRATION.md` section-2 statements have already been applied (to avoid "Duplicate column name" errors).

### Migration SQL to run
Run these statements once via phpMyAdmin's SQL tab (or your MySQL client). They are additive and safe for existing rows.

```sql
-- Run these only if not already applied:
ALTER TABLE staff
  ADD COLUMN status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
  ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1,
  ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN last_login_at DATETIME DEFAULT NULL,
  ADD COLUMN password_changed_at DATETIME DEFAULT NULL;

ALTER TABLE requests
  ADD COLUMN remarks VARCHAR(255) NOT NULL DEFAULT '',
  ADD COLUMN processed_by VARCHAR(50) NOT NULL DEFAULT '',
  ADD COLUMN processed_at DATETIME DEFAULT NULL;

CREATE TABLE IF NOT EXISTS barangay_settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(60) NOT NULL,
  setting_value TEXT NOT NULL,
  updated_by VARCHAR(50) NOT NULL DEFAULT '',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE requests
  ADD COLUMN verification_code CHAR(64) DEFAULT NULL,
  ADD COLUMN captain_signatory VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN captain_signature_file VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN cert_document_hash CHAR(64) DEFAULT NULL,
  ADD UNIQUE KEY uq_requests_verification (verification_code);

-- The certificate_edits table (needed for the Editable Certificate feature):
CREATE TABLE IF NOT EXISTS certificate_edits (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    request_id INT UNSIGNED NOT NULL,
    edited_by VARCHAR(50) NOT NULL DEFAULT '',
    edited_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reason VARCHAR(255) NOT NULL DEFAULT '',
    old_values TEXT NOT NULL,
    new_values TEXT NOT NULL,
    old_verification_code CHAR(64) DEFAULT NULL,
    new_verification_code CHAR(64) DEFAULT NULL,
    KEY idx_certificate_edits_request (request_id),
    KEY idx_certificate_edits_edited_at (edited_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

If a statement reports `Duplicate column name` or `Duplicate key name`, remove only the existing column/key clauses from that statement and run the remaining clauses. Never drop columns or tables to force the migration.

### After migration
1. Tell me the migration was applied successfully.
2. I will re-run baseline checks and update HANDOFF.md.
3. Then proceed with `docs/MIGRATION.md` section 4 (post-migration settings: Official site URL, signature image, QR verification test).

### Important notes
- `config/database.php` is gitignored and not present locally — I cannot run the migration from this machine; it must be run against your InfinityFree database directly.
- The code can run briefly on the old schema, but certificate QR verification and editable certificates will not work until the migration is applied.
