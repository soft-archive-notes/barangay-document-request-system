# Barangay Document Request System

A small PHP/MySQL portal for requesting barangay documents online. Residents submit a request, receive a reference number and QR claim stub, and can check the request's status online. Staff log in to review, approve or reject requests, print certificates, and update the office's public availability status.

Supported documents: Certificate of Indigency, Barangay Clearance, Certificate of Residency, Business Clearance, Good Moral Character, First-Time Jobseeker Certification, and Cedula Certification.

## Features

- Public request form with client and server validation, unique reference numbers, QR codes, and rate limiting.
- **Minor applicants (15–17) with parent/guardian consent:** applicants must be at least 15. Indigency, Residency, Good Moral, and Jobseeker accept ages 15+; Clearance accepts 15–17 only for first-time jobseeking (`Employment` purpose), otherwise 18+; Business, Cedula, and other Clearance purposes remain 18+. Ages are computed and rules enforced server-side. Eligible minors must provide parent/guardian name, relationship, contact number, and consent (exact bilingual wording); staff confirm consent in person before saving and at pickup. Certificates print the actual age with no guardian line; guardian details are visible only to staff (dashboard/claim stub/admin CSV) and never on the public tracking or verification pages. Younger applicants must file at the barangay hall through a parent/guardian. See `docs/MIGRATION.md` for the additive guardian columns.
- Public **Track a Request** page (`track.php`) using reference number + last name. It shows only document type, status, dates, and staff remarks.
- Live office availability (`open`, `limited`, `closed`) updated by staff and shown on the public pages.
- Staff login with per-username and per-IP rate limits, session hardening, idle and absolute timeouts, plus a **My Account** page for changing your own password.
- Admin page for adding staff, resetting temporary passwords, disabling/enabling accounts, and changing roles. The last active admin cannot be disabled or demoted.
- Staff dashboard with filters, pagination, lookup by typed reference or QR scan, approve/reject with an optional remark for the resident, fee/exemption/OR and release recording, and certificate printing.
- **Fees, exemptions, OR & release flow:** admin **Barangay Settings** has a configurable per-document fee table (label, amount, Free flag) and bilingual exemption reasons (`CODE | English | Filipino`); no legal policy is hard-coded. On approval staff see the auto-filled fee, can waive with a configured exemption (stores PHP 0.00, no OR required), enter an optional OR number (duplicate ORs warn but allow one OR across documents), and mark release; approved cards can update fee/OR/release later. The public form shows the fee schedule and exemptions, and claim stubs, Track Request, the daily release log, dashboard/report CSVs, and the monthly fee summary show fee/exemption/OR/release data. All documents are free by default (PHP 0.00 + Free ticked; still editable if policy changes). No online payment is collected.
- **Admin monthly reports & treasurer CSV:** admin-only `staff/reports.php` shows a month picker with KPI cards (total, approved, rejected, pending, average turnaround), online vs walk-in source share, top document types, senior-citizen share, repeat-requester count (aggregate only), and fee/exemption/OR totals. Includes a printable A4 report (browser Print / Save as PDF), monthly summary CSV, raw-detail CSV with warning, and a date-ranged treasurer reconciliation CSV. Breakdown cells with fewer than 5 are suppressed; exports are admin-only, formula-safe, and logged.
- **Digital-first certificate verification:** every approved certificate gets a QR code linking to the public `verify.php` page with an HMAC-signed verification code. The certificate is signed/issued under the Punong Barangay's name (snapshotted at approval) and carries a SHA-256 document fingerprint. The verification page shows only minimal status (Valid / Expired / Revoked / Replaced), document title, masked holder name, issue/expiry dates, and short fingerprint (no full name, reference, purpose, address, birthdate, sex, or contact details), supports admin revocation and optional expiry, is rate-limited, and sends `no-store` / `noindex` headers.
- **White-label profile & branding:** admin **Profile & Branding** (`staff/profile.php`) exports/imports public barangay configuration as JSON (no HMAC key, audit anchor, signature filename, staff, resident data, or logs) and uploads validated PNG replacements for the certificate seal and secondary logo (cache-busted URLs). See `docs/WHITE_LABEL.md`.
- **Backup & continuity:** admin **Backup & Continuity** (`staff/backup.php`) streams a timestamped SQL/SQL.gz database dump directly to the browser (never stored on the server), logs each download, and shows a last-backup reminder after 7 days. See `docs/BACKUP_RESTORE.md` for the weekly policy and restore test.
- **Printable daily release log:** `staff/release-log.php?date=YYYY-MM-DD` lists approved/released requests for an Asia/Manila day with staff/treasurer signature lines and fee/exemption/OR columns (shown automatically once the fees/OR database upgrade is applied).
- Admin-only activity log page with filters, pagination, and CSV export. Admin-only request CSV export from the dashboard.
- Barangay Settings page (admin) for barangay details, officials, official site URL used in QR codes, optional Punong Barangay signature image, the `SAMPLE - NOT VALID` watermark, processing targets, retention/QR validity, and the configurable fee schedule/exemption reasons. Certificates read these settings and include the request reference number. Certificate QR uses a 600px canvas, low-density error correction, and a 1.55in white quiet-zone box for reliable phone scanning.
- Security headers, forced HTTPS on production, deny rules for config/backups, PDO prepared statements, output escaping, CSRF tokens, and session revocation after password/account changes.

## Requirements

- PHP 8.1 or newer with PDO MySQL and mbstring
- MySQL or MariaDB
- HTTPS (required for secure session cookies and camera-based QR scanning)

## Setup (fresh install)

1. Create a MySQL database and import `schema.sql`.
2. Copy `config/database.example.php` to `config/database.php` and fill in the host, database name, username, and password.
3. Create the first admin account. Generate a password hash, then insert the row through your database manager:

   ```bash
   php -r 'echo password_hash("choose-a-strong-password", PASSWORD_DEFAULT), PHP_EOL;'
   ```

   ```sql
   INSERT INTO staff (username, password_hash, role)
   VALUES ('admin', '<paste-the-hash-here>', 'admin');
   ```

   The default row is active and does not force a password change. After logging in, change the password from **My Account**.

4. Upload the site over HTTPS. Keep `config/database.php`, `deploy.sh`, and the FTP password file out of version control and out of public backups.
5. In **Staff & Settings → Barangay Settings**, replace the sample officials and barangay details (or import a profile JSON from **Profile & Branding**). Set the **Official site URL** to the final HTTPS address before issuing live certificates (QR codes point to it). Optionally upload a Punong Barangay signature image (PNG/JPG/WebP up to 512 KB). Replace the certificate images `staff/seal.png` and `staff/bagong.png` from **Profile & Branding** (valid PNG, ≤1 MB) or File Manager/deploy. Keep the `SAMPLE - NOT VALID` watermark until the barangay officially authorizes live certificates.

## Certificate verification

Approved requests receive a random 64-character verification code, snapshots of the Punong Barangay signatory name and signature image, and a SHA-256 document fingerprint. The certificate prints a QR code for `https://<official-site>/verify.php?code=...&sig=...` (the `sig` HMAC is added once the server signing key is generated), the short fingerprint, the signatory's name, and the snapshotted signature image. Scanning the QR opens the verification page:

- Valid approved record: shows **Valid certificate**, document title, masked holder name (e.g. `J. Dela Cruz`), issue date, expiry date (or "No expiry"), and short fingerprint. If expiration passed it shows **Expired**; an admin-revoked QR shows **Revoked**; an edited certificate's old QR shows **Replaced / Outdated**. If the certificate watermark is enabled, a sample notice is shown too.
- Unknown, malformed, signature-mismatched, pending, or rejected codes: all return the same generic **Not verified** message with no personal data or reference number.
- Changing the certificate text (name, purpose, date, signatory) changes the fingerprint, and editing an approved certificate rotates the verification code so the old QR becomes **Replaced / Outdated**. The signatory is also snapshotted at approval, so later settings edits do not alter old certificates.
- Admin settings: **QR validity (days, 0 = never expires)** sets expiry on newly issued/re-issued codes; revocation with a required reason is available on approved requests in the staff dashboard. Legacy unsigned QR links from earlier versions remain valid; a supplied signature must match. After a retention purge, a minimal verification tombstone keeps old QR codes returning Valid/Expired/Revoked/Replaced without resident PII.
- Admin **Activity Log** shows the tamper-evident hash chain status and head hash, with a one-click head digest download for off-site anchoring. Admin **Data Retention** previews and purges old requests/edit history/logs/tombstones/rate-limit rows only after typing `PURGE` (default retention 0 = keep forever).

Existing approved requests are issued these fields (including the then-current signatory and signature image) the first time their certificate is opened after the migration. Later changes to the Punong Barangay settings or signature image do not alter already-issued certificates. Uploaded signature images live in `staff/signatures/` (ignored by Git/deploy; preserved on the server like the logo files), and old image files are kept while any issued certificate references them.

## Upgrading an existing installation

The new code is written to keep working on the old schema where possible, but full features need the database changes. See **[docs/MIGRATION.md](docs/MIGRATION.md)** for the one-time SQL migration, backup steps, and post-migration checks. Run the migration **before** deploying the new files to the live site, and back up the database first.

## Deployment

`deploy.sh` mirrors the project to `REMOTE_DIR` using FTPS and verifies the server certificate. It excludes local credentials, backups, tests, docs, and schema files. Adjust `FTP_HOST`, `FTP_USER`, and `REMOTE_DIR` with environment variables if needed; the password is read from `$HOME/.infinityfree_ftp_pass` or prompted.

The deploy script preserves `config/database.php` and the server-side certificate images `staff/seal.png` and `staff/bagong.png` because they are excluded from the mirror. Review a dry run first:

```bash
DRY_RUN=1 ./deploy.sh
```

Manual zip deploys must not include a top-level `htdocs/` folder and must be extracted inside `htdocs`. See `docs/OPERATIONS.md`.

HTML and PHP responses are sent with `Cache-Control: no-store` so deployments and office-status changes appear immediately. Static CSS/JS/images are cached for 7 days and loaded with a `?v=YYYYMMDD` query string; bump that token in the pages whenever an asset changes (current release token: `20261225`).

## Security notes

- Change the database and FTP passwords after any exposure, and keep `config/database.php` and `$HOME/.infinityfree_ftp_pass` at mode `600`.
- Root `.htaccess` redirects to HTTPS, blocks backup/Git/Kilo metadata paths and file extensions, revalidates HTML/PHP, caps static-asset caching, and adds security headers (CSP, HSTS, COOP, CORP, nosniff, frame options).
- `staff/auth.php` is include-only and returns 404 for direct requests; `track.php` sends noindex/no-store headers; `/favicon.ico` is a generic placeholder icon (no official barangay seal is invented). Demo branding placeholders remain clearly marked as demo until real barangay data and artwork are supplied.
- Login and submission rate limits trust proxy headers only from Cloudflare's published IP ranges or from proxies listed in the `RL_TRUSTED_PROXIES` environment variable (comma-separated IPs/CIDRs).
- Passwords use `password_hash`/`password_verify`; new passwords must be at least 10 characters and at most 72 bytes. Unknown usernames are verified against a dummy hash to reduce timing differences.
- Changing a password, resetting a password, disabling an account, or changing a role increments `session_version`, so existing sessions are rejected on their next request. Role and active status are also re-read from the database on every staff page request.
- Staff pages send `Cache-Control: no-store`. The public tracking page is rate-limited and returns only minimal, non-sensitive fields. `verify.php` accepts only 64-character hex verification codes (optionally with a matching HMAC signature; legacy unsigned links remain valid), is rate-limited per IP, returns a generic not-found page for every invalid case, and shows only minimal validity data with a masked name — never full name, reference, purpose, address, birthdate, sex, contact details, signatory, or staff usernames.
- Activity log rows are hash-chained (`prev_hash`/`entry_hash` over row id, staff, action, request reference, timestamp, previous hash) with transactional appends; admins can verify the chain and download the current head digest for off-site anchoring. Retention purges keep a stored anchor for purged log prefixes.
- Signature uploads are admin-only, CSRF-protected, limited to PNG/JPG/WebP up to 512 KB, verified with `finfo` and `getimagesize`, saved with random filenames under `staff/signatures/`, and that folder denies script execution. Local signature files are not committed or included in deployment zips.
- CSRF tokens are required on every state-changing POST. Do not add state-changing GET endpoints.
- If you use another CDN or external script, update the Content-Security-Policy in `.htaccess` and add SRI attributes. Prefer self-hosted files.

## Checks

Run the local checks before deploying:

```bash
./tests/run.sh
```

The script lints all PHP files, syntax-checks the vendored JavaScript when Node.js is available, and runs unit checks for rate-limit IP handling, office-status normalization, password policy, username validation, settings validation (including HTTPS site URL and official PH holiday defaults), processing target dates, CSV formula-injection protection, certificate verification helpers (code format, fingerprint changes, canonical URL, signature filename rules), profile export/import validation and secret exclusion, backup SQL escaping/reminder helpers, release-log date bounds, certificate logo cache-busting, cache headers/asset versioning, `staff/auth.php` direct-access guard, `track.php` noindex, and the favicon container.

See **[docs/TEST_PLAN.md](docs/TEST_PLAN.md)** for the manual test cases to run on a staging/local database before going live. See **[docs/OPERATIONS.md](docs/OPERATIONS.md)** for backups, privacy, retention, and incident checklists, plus **[docs/WHITE_LABEL.md](docs/WHITE_LABEL.md)** and **[docs/BACKUP_RESTORE.md](docs/BACKUP_RESTORE.md)** for multi-barangay setup and restore drills.
