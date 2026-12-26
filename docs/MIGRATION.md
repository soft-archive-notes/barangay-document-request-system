# Database Migration Guide

These changes add account lifecycle fields, request remarks/processing metadata, the barangay settings table, digital certificate verification fields (verification code, signatory snapshot, document fingerprint, expiry/revocation), the request source column, parent/guardian fields for minor applicants (15–17), fee/exemption/OR/release fields, the tamper-evident activity-log hash chain, and minimal verification tombstones for retention cleanups.

> **Back up the live database first.** In InfinityFree/phpMyAdmin, export the current database to a safe location outside `htdocs`. Do not place `.sql` files in the web root (the root `.htaccess` blocks them, but keep backups off the server anyway).

## 1. Preview current schema (optional)

```sql
DESCRIBE staff;
DESCRIBE requests;
SHOW TABLES LIKE 'barangay_settings';
```

## 2. Apply the migration

Run these statements once through phpMyAdmin's SQL tab (or your MySQL client). They are additive and safe for existing rows.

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

ALTER TABLE requests
  ADD COLUMN verification_code CHAR(64) DEFAULT NULL,
  ADD COLUMN captain_signatory VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN captain_signature_file VARCHAR(120) NOT NULL DEFAULT '',
  ADD COLUMN cert_document_hash CHAR(64) DEFAULT NULL,
  ADD UNIQUE KEY uq_requests_verification (verification_code);

ALTER TABLE requests
  ADD COLUMN consent_given_at DATETIME DEFAULT NULL;

ALTER TABLE requests
  ADD COLUMN privacy_notice_version VARCHAR(20) NOT NULL DEFAULT '';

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

ALTER TABLE requests
  ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'online',
  ADD COLUMN verification_expires_at DATE DEFAULT NULL,
  ADD COLUMN verification_revoked_at DATETIME DEFAULT NULL,
  ADD COLUMN verification_revoked_reason VARCHAR(255) NOT NULL DEFAULT '';

ALTER TABLE requests
  ADD COLUMN guardian_name VARCHAR(100) NOT NULL DEFAULT '',
  ADD COLUMN guardian_relationship VARCHAR(50) NOT NULL DEFAULT '',
  ADD COLUMN guardian_contact VARCHAR(50) NOT NULL DEFAULT '',
  ADD COLUMN guardian_consent_at DATETIME DEFAULT NULL;

ALTER TABLE requests
  ADD COLUMN fee_amount DECIMAL(10,2) DEFAULT NULL,
  ADD COLUMN fee_exempt TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN exemption_code VARCHAR(40) NOT NULL DEFAULT '',
  ADD COLUMN or_number VARCHAR(40) NOT NULL DEFAULT '',
  ADD COLUMN released_at DATETIME DEFAULT NULL,
  ADD COLUMN released_by VARCHAR(50) NOT NULL DEFAULT '',
  ADD KEY idx_requests_or_number (or_number);

ALTER TABLE logs
  ADD COLUMN prev_hash CHAR(64) NOT NULL DEFAULT '',
  ADD COLUMN entry_hash CHAR(64) NOT NULL DEFAULT '';

CREATE TABLE IF NOT EXISTS verification_tombstones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code CHAR(64) NOT NULL,
    request_number VARCHAR(32) NOT NULL DEFAULT '',
    document_type VARCHAR(30) NOT NULL DEFAULT '',
    issued_at DATETIME DEFAULT NULL,
    expires_at DATE DEFAULT NULL,
    masked_name VARCHAR(120) NOT NULL DEFAULT '',
    status VARCHAR(20) NOT NULL DEFAULT 'valid',
    revoked_at DATETIME DEFAULT NULL,
    revoked_reason VARCHAR(255) NOT NULL DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tombstones_code (code),
    KEY idx_tombstones_issued (issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

```

If you are on an older revision, run all statements above. If a statement reports `Duplicate column name` or `Duplicate key name`, remove only the existing column/key clauses from that statement and run the remaining clauses — for example, if `source` already exists, run only the new `verification_*` clauses from that `ALTER TABLE requests` statement. Never drop columns or tables to force the migration.

### Option B — run it from the app (no phpMyAdmin needed)

An admin account can apply the same additive changes from the browser:

1. Back up the database first (phpMyAdmin → Export), as described above.
2. Log in as an **admin** and open **Staff accounts → Database Upgrade**
   (`staff/db-upgrade.php`).
3. The page lists every table, column, and index as **Applied / Missing**.
   Type `UPGRADE` and submit; only the missing items are applied.
4. Reload the page — every row should read **Applied**. The run is recorded in
   the activity log.

The page never drops, renames, or truncates anything, skips what already
exists, and is safe to submit twice. Staff accounts (non-admin) cannot open it.
You may delete `staff/db-upgrade.php` from the server after the upgrade if you
prefer, though leaving it in place is harmless.

`barangay_settings` is also created automatically the first time settings are loaded, but creating it here keeps the schema explicit.

## 3. Verify

```sql
DESCRIBE staff;
DESCRIBE requests;
DESCRIBE barangay_settings;
SELECT id, username, role, status, session_version, must_change_password FROM staff;
-- Confirm guardian columns exist:
SHOW COLUMNS FROM requests LIKE 'guardian_%';
```

All existing staff should show `status = 'active'`, `session_version = 1`, `must_change_password = 0`. Existing requests should show empty remarks/processed fields, `verification_code = NULL`, empty `captain_signatory`, empty `captain_signature_file`, and `cert_document_hash = NULL`; existing rows default to `source = 'online'`, empty revocation fields, `fee_amount = NULL` until updated, `fee_exempt = 0`, and empty `exemption_code`/`or_number`/`released_at`/`released_by`. New submissions from the staff walk-in form record `source = 'walk_in'`. Existing approved requests get verification fields (including the current signatory/signature snapshot) the first time their certificate is opened after the migration; new approvals get them immediately. Existing requests should show `consent_given_at = NULL` and empty `privacy_notice_version`; new submissions record the consent timestamp and notice version (`1.0`). Existing activity log rows have empty `prev_hash`/`entry_hash` and are reported as a legacy prefix; the next logged action starts the hash chain. Existing requests should show empty `guardian_name`/`guardian_relationship`/`guardian_contact` and `guardian_consent_at = NULL`; new submissions by eligible minor applicants (ages 15–17) record the parent/guardian details and consent timestamp. Minor submissions fail safely with an upgrade error until these columns exist, so run the migration before opening minor applications.

Confirm the new columns, indexes, and tables with:

```sql
DESCRIBE requests;
SHOW INDEX FROM requests WHERE Key_name IN ('uq_requests_verification', 'idx_requests_or_number');
DESCRIBE logs;
DESCRIBE certificate_edits;
DESCRIBE verification_tombstones;
```

## 4. Post-migration settings

1. Log in as admin and open **Staff & Settings → Barangay Settings**.
2. Set **Official site URL** to the final HTTPS address (for example `https://your-site.infinityfreeapp.com`). The certificate QR code uses this URL; changing domains later would break previously printed QR codes.
3. Optionally upload the Punong Barangay signature image (PNG/JPG/WebP, 512 KB max) and save. Existing certificates keep the signature image they were issued with; replacing or removing the current signature does not change already-issued certificates.
4. Under **Fees, Exemptions & OR**, enter the barangay's own per-document fee label, amount, and Free flag, plus the editable exemption reasons (`CODE | English label | Filipino label`). Defaults are all documents free (0.00 + Free ticked) with editable sample reasons; nothing is hard-coded. Staff can waive fees with an exemption code, record an optional OR number (duplicates warn but are allowed so one OR can cover several documents), and mark release time. No online payment is collected.
5. Optionally set **QR validity (days)** and the retention windows under **Retention & QR Validity** (0 = never expires / keep forever). The QR signing key is generated automatically by the server and is preserved when settings are saved; do not reset it after certificates are printed.
6. Open the certificate for an approved request and scan the QR with a phone: the verification page should show **Valid certificate** (or Expired/Revoked/Replaced), document type, masked holder name, issue date, expiry date, and a short fingerprint matching the certificate. The page intentionally hides the full name, purpose, address, birthdate, and contact details.
7. Admin-only: open **Activity Log** to confirm the audit chain shows **intact** and displays the chain head hash; **Data Retention** previews and runs purges only after typing `PURGE` (keep a database backup first).

## 5. Deploy order

1. Put the site in a low-traffic window.
2. Back up the database.
3. Run the SQL above (including the new `requests` verification columns/index).
4. Upload the new files using a clean zip (no top-level `htdocs/` folder, no `.sql`, no `tests/`, no `docs/`, no `README.md`, no `CHANGELOG.md`, no `deploy.sh`, no `config/database.php`, no local `staff/signatures/`). Extract **inside** `htdocs`; make sure `verify.php` and `config/verification.php` are included.
5. Confirm `config/database.php`, `staff/seal.png`, and `staff/bagong.png` are still present on the server. If you had uploaded a signature image to the server before, confirm `staff/signatures/` and its `.htaccess` are still present (do not overwrite that folder).
6. Confirm `.htaccess` includes the new security headers and `config/.htaccess` is present.
7. Log in as staff/admin through HTTPS, set the Official site URL/signature, and run the checks in `docs/TEST_PLAN.md`, including scanning a printed/saved certificate QR with a phone.
8. Remove the uploaded zip from the server.

The code can run briefly on the old schema (settings auto-create; remarks fall back to old behavior; account status/role actions that need new columns show a migration message; certificates render without a QR block; verification requests return the generic not-found page; fee/OR/release controls show a migration notice and the release log/reports keep their legacy columns; adult submissions still work, while minor submissions show an error until the guardian columns are added), but existing sessions will not be revocable, forced password change will not work, fee/OR/release tracking will be unavailable, minor/guardian tracking will fail safely, and certificate QR verification will not be available until the migration is applied.

## 6. Rollback notes

- Code rollback: re-upload the previous zip/revision while keeping the new columns. The old code ignores extra columns and tables, so a schema rollback is usually unnecessary.
- If you must remove columns/tables, restore from the database backup instead of dropping columns manually. Do not drop columns while the new code is active.
- If a deployment is wrong (for example a nested `htdocs/htdocs` folder), do not delete the outer `htdocs` tree blindly. Remove only the wrongly extracted folder and re-extract a verified clean zip directly inside `htdocs`.

## 7. Password policy for new/reset passwords

- Minimum 10 characters, maximum 72 bytes (bcrypt limit).
- Cannot match the username, be only spaces, be a single repeated character, or be on a short common-password list.
- Staff added by an admin and accounts whose password is reset by an admin must change the temporary password at next login.
- Existing passwords continue to work; they are rehashed automatically on successful login if PHP's default algorithm changes.
