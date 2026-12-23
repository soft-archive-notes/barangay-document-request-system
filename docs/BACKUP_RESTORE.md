# Backup and Restore Guide

## Why backups matter

The database holds resident requests (personal data), certificate verification fields, audit-chain logs, and staff accounts. A backup is the only recovery path if the database is accidentally changed, purged, or corrupted. An untested backup is not a verified backup.

**Backups contain secrets and personal data** — including resident records, staff password hashes, the QR signing key, and settings. Never commit a backup to Git, never place it under `htdocs` or any public folder, and never upload it to chat/temporary file hosts. Keep backups access-controlled (encrypted if possible) and delete expired copies according to barangay policy.

## Backup policy

- **At least weekly during active use.**
- **Before** every database migration, deploy, retention purge, bulk edit, or demo data reset.
- **After** any schema or bulk data change if you want a post-change restore point.
- **Free hosting may not provide cron jobs.** Use the manual admin backup page on a fixed weekly schedule (for example every Monday morning) and add it to the barangay operations calendar. If the host later provides cron/scheduled tasks, an external job can call the backup flow or export via phpMyAdmin on the same schedule.
- **Store off-site:** keep downloads outside the hosting account (encrypted drive or barangay admin PC with access control). Keep at least the current and previous week's backups.
- **Retention:** backups inherit the same retention/access rules as live data. Delete old copies securely when they are no longer needed; do not keep indefinite copies on shared devices.
- **File backups are separate:** the database dump does not include `config/database.php`, `staff/seal.png`, `staff/bagong.png`, `staff/signatures/*`, or `.htaccess`. Back up server files separately when changing hosting.

## Downloading a backup from the portal

1. Log in as an **admin** and open **Staff & Settings → Backup & Continuity** (`staff/backup.php`).
2. Check the **Last backup** card:
   - Shows the last recorded backup timestamp and age.
   - Shows a reminder when no backup is recorded or when the last backup is older than 7 days.
3. Click **Download database backup** and confirm the warning.
4. The browser downloads a file named `barangay-backup-YYYYMMDD-HHMMSS.sql.gz` (gzip when PHP zlib is available) or `.sql` otherwise.

How it works:

- The dump is streamed directly to your browser response with `Cache-Control: no-store`; no backup file is written under `htdocs` or anywhere else on the server.
- It contains `SET NAMES utf8mb4`, `SET FOREIGN_KEY_CHECKS=0`, `DROP TABLE IF EXISTS` + `SHOW CREATE TABLE` for every table, and batched `INSERT` statements (50 rows per statement) for all data.
- The download action is recorded in the **Activity Log** and updates the `last_backup_at` setting used by the reminder.
- Only admins can open the page or start a download (staff get HTTP 403); the download is CSRF-protected and requires confirmation.
- If the page reports an error, no file was produced; check server error logs and try again. Do not treat a failed download as a backup.

## Restore procedure (test first)

Always test a restore into a **separate test database** before relying on the procedure for a real incident. Do not overwrite the live database until you are sure the dump is good and you have a copy of the current live database.

### 1. Prepare a fresh target database

1. Create a new empty MySQL/MariaDB database (for example `barangay_restore_test`) with a dedicated user.
2. Note the credentials in a temporary local-only config; do not commit them.

### 2. Decompress and inspect the backup (optional)

```bash
# Gzip dump:
gzip -t barangay-backup-YYYYMMDD-HHMMSS.sql.gz
gzip -dc barangay-backup-YYYYMMDD-HHMMSS.sql.gz | head -40

# Plain SQL:
head -40 barangay-backup-YYYYMMDD-HHMMSS.sql
```

### 3. Import the dump

**Via phpMyAdmin (shared hosting):**

1. Select the empty test database.
2. Open **Import**, choose the `.sql.gz` or `.sql` file, and run the import.
3. Confirm all tables are listed and no import errors appear.

**Via MySQL client (if available):**

```bash
# Gzip
gzip -dc barangay-backup-YYYYMMDD-HHMMSS.sql.gz | mysql -h HOST -u USER -p DATABASE

# Plain SQL
mysql -h HOST -u USER -p DATABASE < barangay-backup-YYYYMMDD-HHMMSS.sql
```

### 4. Verify the restore

Run these checks against the restored database:

```sql
SHOW TABLES;
SELECT COUNT(*) FROM requests;
SELECT COUNT(*) FROM staff;
SELECT COUNT(*) FROM logs;
SELECT COUNT(*) FROM barangay_settings;
SELECT MAX(id) FROM requests;
```

Then point a **test copy** of the app (never the production site while testing) at the restored database and verify:

- Admin/staff login works with an existing account.
- Dashboard lists existing requests with correct statuses.
- An approved request's certificate opens, seal/logo appear, and its QR verification page shows the expected status/fingerprint.
- **Activity Log** shows the audit chain intact (or reports the expected legacy prefix).
- **Barangay Settings**, **Profile & Branding** export, **Monthly Report**, and **Daily Release Log** load.
- Backup page reminder and settings (`app_base_url`, watermark, retention, HMAC key) match the backup time.

> Note: QR codes printed before the backup remain valid only if the restored database contains the same `verification_hmac_key` and request verification rows; the dump includes both. Keep the signing key secret like the rest of the dump.

### 5. Restore to production (only if needed)

1. Put staff on notice / pause request intake if practical.
2. Take a backup of the **current** live database first (even if it is damaged) so the restore itself is reversible.
3. Import the chosen dump into the live database through phpMyAdmin (or host database tools). The dump drops and recreates each table.
4. Re-check the live site over HTTPS: public form, track, verify, staff login, certificate print, release log, backup page.
5. Re-download a fresh backup after the restore and store it securely.
6. Record the incident, restore point timestamp, and who performed it in `~/LOG.md` or the barangay operations record (not in a public web page).

## File-level recovery notes

- **Branding files**: `staff/seal.png`, `staff/bagong.png`, and uploaded signature files in `staff/signatures/` are not in the SQL dump. Keep copies when migrating hosts. Signature filenames are snapshotted in `requests.captain_signature_file`; restoring the DB without matching signature files makes old certificates show no signature rather than breaking the certificate.
- **Database credentials**: `config/database.php` is server-only/untracked; keep a secure copy outside version control for host recovery.
- **Deployment files**: re-deploy application code from Git/clean package if server files are lost; never include `config/database.php`, local signatures, or backups in a deploy package.
- **Uploaded profile JSON**: not a database backup. Use it to bootstrap public barangay settings on a fresh install, not to restore requests/logs/staff.

## Restore test log

Record each restore drill here (without secrets or resident data):

| Date | Backup file (no path/secrets) | Tested by | Result / notes |
|---|---|---|---|
| | | | |
