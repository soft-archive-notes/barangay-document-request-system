# Migration and Setup Notes

## Recommended: fresh database

The capstone is meant to run on its **own database and hosting folder/subdomain**. On a fresh database, import `schema.sql` through phpMyAdmin or the MySQL client, then create the first admin account as described in `README.md`. No migration is needed.

> **Back up before changing an existing database.** Export the current database to a safe location outside `htdocs`. Keep `.sql` files off the web root.

## Reusing an existing database

If you are reusing a database created by the full multi-document system (or an older release), the capstone needs these additive columns and index:

```sql
ALTER TABLE requests
  ADD COLUMN verification_code CHAR(64) DEFAULT NULL,
  ADD COLUMN captain_signatory VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN captain_signature_file VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN cert_document_hash CHAR(64) DEFAULT NULL,
  ADD UNIQUE KEY uq_requests_verification (verification_code);
```

If the database predates the account-lifecycle, remarks, and settings changes, also apply:

```sql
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
```

If a statement reports `Duplicate column name` or `Duplicate key name`, remove only the already-existing clauses and run the rest. Never drop columns or tables to force a migration.

### Non-clearance records in a reused database

Existing rows with other document types are left untouched in the database for audit, but this capstone only lists, tracks, prints, and verifies `document_type = 'clearance'` rows. New submissions for other document types are rejected by the API.

### Verify

```sql
DESCRIBE requests;
SHOW INDEX FROM requests WHERE Key_name = 'uq_requests_verification';
```

Existing approved clearance rows receive verification fields (including the then-current signatory and signature snapshot) the first time their certificate is opened after migration. New approvals receive them immediately.

## Post-migration settings

1. Log in as admin and open **Staff & Settings → Barangay Settings**.
2. Set **Official site URL** to the final HTTPS address (for example `https://your-clearance-site.infinityfreeapp.com`). QR codes use this URL; changing domains later breaks previously printed QR codes.
3. Optionally upload the Punong Barangay signature image (PNG/JPG/WebP, 512 KB max). Existing clearances keep the signature image they were issued with.
4. Open an approved clearance and scan its QR code: the verification page should show **Verified Digital Copy**, the signatory, and a fingerprint matching the printed short fingerprint.

## Deploy order

1. Put the site in a low-traffic window and back up the database.
2. Apply the SQL above (fresh install: import `schema.sql`).
3. Upload the new files using a clean zip with no top-level `htdocs/` folder, no `.sql`, no `tests/`, no `docs/`, no `README.md`, no `CHANGELOG.md`, no `deploy.sh`, no `config/database.php`, and no local `staff/signatures/`. Extract **inside** `htdocs`. Make sure `verify.php`, `config/document.php`, and `config/verification.php` are included.
4. Confirm `config/database.php`, `staff/seal.png`, and `staff/bagong.png` are still present on the server. If a signature had already been uploaded, confirm `staff/signatures/` and its `.htaccess` are still present (do not overwrite that folder).
5. Log in through HTTPS, set the Official site URL/signature, and run the checks in `docs/TEST_PLAN.md`, including scanning a printed/saved clearance QR with a phone.
6. Remove the uploaded zip from the server.

The code can run briefly on the old schema (certificates render without a QR block; `verify.php` returns the generic not-found page), but certificate QR verification is unavailable until the new columns/index exist.

## Rollback notes

- Code rollback: re-upload the previous files while keeping the added columns. The old code ignores extra columns and tables, so a schema rollback is usually unnecessary.
- Do not drop columns while the new code is active. If data must be restored, use the database backup.
- If a deployment is nested (`htdocs/htdocs`), remove only the wrongly extracted folder and re-extract a verified clean zip directly inside `htdocs`.
