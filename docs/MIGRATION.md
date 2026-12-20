# Migration and Setup Notes

## Recommended: fresh database

The capstone is meant to run on its **own database and hosting folder/subdomain**. On a fresh database, import `schema.sql` through phpMyAdmin or the MySQL client, then create the first admin account as described in `README.md`. No verification or signature migration is needed because those features are placeholders for now.

> **Back up before changing an existing database.** Export the current database to a safe location outside `htdocs`. Keep `.sql` files off the web root.

## Reusing an existing database

If you reuse a database created by the full multi-document system (or a current release), **no new columns or indexes are required for this capstone.**

The capstone expects these already-present tables:

- `staff` with account-lifecycle columns (`status`, `session_version`, `must_change_password`, `last_login_at`, `password_changed_at`)
- `requests` with `remarks`, `processed_by`, `processed_at`
- `office_status`, `logs`, `rate_limits`, and `barangay_settings`

If any are missing from a much older database, apply only the additive SQL that applies:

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

Existing rows with other document types are left untouched in the database for audit, but this capstone only lists, tracks, and prints `document_type = 'clearance'` rows. New submissions for other document types are rejected by the API.

### Verify

```sql
DESCRIBE requests;
```

You should see the standard request columns including `remarks`, `processed_by`, and `processed_at` — no verification or signature columns are required.

## Post-migration settings

1. Log in as admin and open **Staff & Settings → Barangay Settings**.
2. Review the barangay details, officials, and watermark option. Keep `SAMPLE - NOT VALID` enabled while the system is used for demonstration or testing.
3. Open an approved clearance to confirm the certificate prints the configured details and reference number. The "Certificate Verification & Signature" section is a **Coming soon** placeholder and saves no upload or verification settings.

## Deploy order

1. Put the site in a low-traffic window and back up the database.
2. Apply only the additive SQL above if your database is older (fresh install: import `schema.sql`).
3. Upload the new files using a clean zip with no top-level `htdocs/` folder, no `.sql`, no `tests/`, no `docs/`, no `README.md`, no `CHANGELOG.md`, no `deploy.sh`, no `config/database.php`, and no local `staff/signatures/`. Extract **inside** `htdocs`. Make sure `verify.php`, `config/document.php`, `config/settings.php`, and `staff/certificate.php` are included.
4. Confirm `config/database.php`, `staff/seal.png`, and `staff/bagong.png` are still present on the server. If a `staff/signatures/` folder exists from earlier testing, it can stay; nothing in this release reads it.
5. Log in through HTTPS, review settings, and run the checks in `docs/TEST_PLAN.md`. The `verify.php` page should show the Coming soon placeholder.
6. Remove the uploaded zip from the server.

The capstone runs on the standard schema; no verification columns or indexes are queried.

## Rollback notes

- Code rollback: re-upload the previous files. No schema rollback is needed because this release adds no schema changes.
- Do not drop existing tables/columns that may be in use by another deployment. If data must be restored, use the database backup.
- If a deployment is nested (`htdocs/htdocs`), remove only the wrongly extracted folder and re-extract a verified clean zip directly inside `htdocs`.
