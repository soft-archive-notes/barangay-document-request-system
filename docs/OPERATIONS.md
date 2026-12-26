# Operations, Backup, Privacy, and Security Checklist

## Backups

- **When:** before every database migration or deploy, after any schema or bulk data change, and at least weekly during active use.
- **What:** MySQL database export (SQL) and, less often, a copy of the current application files (excluding secrets if stored in a shared location). Admins can download a timestamped streaming SQL/SQL.gz backup from **Backup & Continuity** (`staff/backup.php`); the page shows the last-backup age and warns after 7 days. Dumps include resident data, staff password hashes, and the QR signing key, so treat them as confidential. See `docs/BACKUP_RESTORE.md` for policy and restore tests.
- **Where:** outside `htdocs` and not publicly reachable. The backup page streams directly to the browser and never writes a dump under the web root. Keep local backups encrypted or access-controlled. Do not commit database dumps, `.env`, FTP passwords, or `config/database.php`.
- **Restore test:** periodically import a backup into a test database and confirm staff/login/requests load. An untested backup is not a verified backup. Log each drill in `docs/BACKUP_RESTORE.md`.
- **Retention:** decide with the barangay how long request records and activity logs are kept. Personal data in backups follows the same retention and access rules as live data. Delete expired exports/backups securely.
- **Before purge:** download a database backup; retention purges are permanent and cannot be undone from the app.
- **Free hosting:** InfinityFree may not provide cron jobs; schedule a manual weekly backup and before every deploy/migration/purge. Use an external cron only if the host supports it.

## Deployment checklist

1. Run `./tests/run.sh` locally; all checks pass.
2. If schema changed, take a database backup and apply migration SQL (see `MIGRATION.md`).
3. Build a clean zip with no secrets/tests/docs/backups and no top-level `htdocs/` folder:
   ```bash
   rm -f ~/storage/shared/Download/barangay-deploy.zip
   zip -rq ~/storage/shared/Download/barangay-deploy.zip . \
     -x '.git/*' '.kilo/*' '.gitignore' 'deploy.sh' 'config/database.php' 'tests/*' 'docs/*' \
        'README.md' 'CHANGELOG.md' '.github/*' 'staff/signatures/*' \
        '*.bak' '*.save' '*.sql' '*.zip' '*.log' 'error_log' \
        'staff/seal.png' 'staff/bagong.png'
   unzip -l ~/storage/shared/Download/barangay-deploy.zip
   ```
   `schema.sql` is intentionally excluded from uploads; keep it in the repository as the schema source and apply migrations through phpMyAdmin. Do not include `config/database.php`, `deploy.sh`, `tests/`, `docs/`, backups, or local signature uploads. `verify.php` and `config/verification.php` must be included.
4. Upload/extract inside `htdocs` (not the account root and not nested).
5. Verify server files: `.htaccess` (hidden files visible), `index.html`, `track.php`, `verify.php`, `api/`, `assets/`, `config/.htaccess`, `config/office.php`, `config/ratelimit.php`, `config/accounts.php`, `config/schema.php`, `config/settings.php`, `config/export.php`, `config/processing.php`, `config/verification.php`, `config/audit.php`, `config/profile.php`, `config/backup.php`, `config/release_log.php`, `config/certificate_render.php`, `config/database.php` (kept), `staff/profile.php`, `staff/backup.php`, `staff/release-log.php`, `staff/seal.png` and `staff/bagong.png` (kept), and `staff/signatures/` if a signature was previously uploaded (kept).
6. Delete the zip from the server.
7. After logging in as admin, set **Official site URL** to the final HTTPS address before issuing certificates; upload replacement seal/logo images from **Profile & Branding** and optionally the Punong Barangay signature image from **Barangay Settings**.
8. Test live in incognito over HTTPS: public status, submit request, tracking page, staff login, office status update, QR lookup, approve with remark, certificate print (settings + watermark + reference + larger QR + fingerprint + logos), scan QR on a phone → `verify.php` verified page, tamper/wrong-code generic page, admin add/reset/disable/role, logs filter/export, head digest download, retention preview, CSV export, profile export/import, backup download + restore drill, release log print, logout, timeout.
9. Confirm sensitive URLs return 403 (`/config/database.php`, `/.git/config`, `/.kilo/*`, `*.sql`), and response headers include CSP, HSTS, nosniff, frame options, COOP/CORP. Confirm HTML/PHP responses send `Cache-Control: no-store...` and `/assets/*` sends `public, max-age=604800`; verify `/favicon.ico` is 200 and `/staff/auth.php` returns 404.
10. Commit and push local changes with a clear message; keep the working tree clean.

### Caching and asset versions

- `.htaccess` sends `no-store` for HTML/PHP entry points so a new deploy is visible immediately instead of remaining in a 30-day browser cache.
- Static CSS/JS/images are cached for 7 days and referenced with `?v=YYYYMMDD` (current token `20261225`). Whenever you edit `assets/portal.css`, `assets/portal.js`, or a vendored script, update the `?v=` value in `index.html`, `track.php`, `flyer.php`, `staff/claim-stub.php`, and/or `staff/dashboard.php` (certificate pages already version `qrcode.min.js`).
- Logo/signature URLs are cache-busted automatically with file mtime + hash; no manual bump needed for those.

### Office status and holiday closures

- The public office status is a manual dashboard setting (`staff/dashboard.php → Barangay Office Availability`) and is not scheduled automatically. Update it when the office opens, closes, or has limited service.
- On 2026-12-25 set **Closed** with note `Closed – Christmas Day.`; on 2026-12-26 set **Closed** with note `Closed – Weekend.` (Saturday).
- Holiday closures in **Barangay Settings → Holiday closures** default to the official Philippine regular holidays and special (non-working) days from Dec 25, 2026 through 2027, based on Proclamation No. 1006, s. 2025 and Proclamation No. 1427, s. 2026. EDSA Day (Feb 25) is a special working day and is excluded. Eid'l Fitr and Eid'l Adha are proclaimed separately — add those dates once announced. The list is editable and target release dates skip these dates plus non-working weekdays.

## Credentials and incident response

- Rotate the InfinityFree FTP password if it appears in terminal output, screenshots, chat, or logs. Update `~/.infinityfree_ftp_pass` (`chmod 600`) and test.
- Rotate the database password if exposed; update `config/database.php` on the server and locally; never print it.
- If a staff account is suspected compromised: log in as admin, **Disable** the account (ends sessions), reset the password if needed, review **Activity Log**, and check recent request/certificate/settings changes.
- If a device/session is lost: change your own password in **My Account**; `session_version` invalidates other sessions for that account. Log out on shared devices.
- Never paste secrets into docs, Git, chat, or screenshots. Do not commit `config/database.php`.

## Data privacy (RA 10173 / Data Privacy Act)

- **Collect only what is needed:** name, sex, birthdate, address, document type, purpose, details, status, remarks, processed-by/at. For eligible minor applicants (15–17), also collect the parent/guardian's name, relationship, contact number, and consent timestamp; do not collect guardian IDs or uploads. Minimum age is 15; Indigency, Residency, Good Moral, and Jobseeker accept 15+, Clearance accepts 15–17 only for first-time jobseeking (`Employment`) and is 18+ otherwise, and Business/Cedula remain 18+. Applicants younger than 15, or 15–17 seeking an 18+ document, must file at the barangay hall through a parent/guardian. Staff must confirm guardian consent in person when encoding and at pickup — a checkbox alone does not prove consent (documented defense limitation). Certificates print actual age with no guardian line; guardian fields appear only in staff views (dashboard, claim stub, admin CSVs) and never on public Track/Verify pages. Avoid adding ID numbers/photos unless officially required and approved.
- **Access:** authenticated staff/admin only for personal data; public tracking requires reference + last name and returns only document type, status, dates, and remarks. The certificate QR contains only the 64-character verification code (plus its HMAC signature in newer QR links) in the official HTTPS URL — no personal data is embedded. `verify.php` shows only Valid/Expired/Revoked/Replaced status, document title, masked holder name (e.g. `J. Dela Cruz`), issue date, expiry date, and short fingerprint; it never shows full name, reference number, purpose, address, birthdate, sex, contact details, signatory, or staff usernames. Unknown/malformed/tampered codes get the same generic not-found page.
- **Logging:** logs contain staff username, action, optional request reference, and timestamp (plus hash-chain fields). Do not log passwords, hashes, full session IDs, or unnecessary personal data. Failed-login logs include the attempted username (admin-visible only) and no password. Each hashed row stores the previous row's hash and its own SHA-256 entry hash over row id, staff, action, request reference, timestamp, and previous hash. Legacy rows before hashing are accepted as a prefix. `staff/logs.php` shows chain integrity and head hash; **Download current head digest** exports a small text file to store off-site as an anchor.
- **Exports:** request, log, monthly summary/detail, and treasurer reconciliation CSVs are admin-only, formula-injection safe, and can contain personal data (summary CSV is aggregate only; detail and treasurer CSVs contain resident data). Store securely, limit access, and delete when no longer needed. The UI warns before export. Log CSV includes `prev_hash`/`entry_hash`. All exports are logged in the activity log. Monthly report breakdown cells with fewer than 5 requests are suppressed. Admin **Profile & Branding** exports/imports public barangay configuration only (no resident data, no HMAC key/audit anchor/signature filename/staff/logs); see `docs/WHITE_LABEL.md`. Admin **Backup & Continuity** streams a full database dump containing resident data, staff password hashes, and the QR signing key; it is logged, never stored on the server, and must be kept outside `htdocs`.
- **Daily release log:** `staff/release-log.php` is available to authenticated staff (and admins) for the front desk/treasurer. It lists approved/released requests for one Asia/Manila day (reference, resident name, document, time, processed/released by, plus fee/exemption/OR columns once the fees/OR database upgrade is applied), logs each view, and prints on A4 with staff/treasurer signature lines. Printed copies contain personal data — store securely and dispose according to retention policy. Overdue/invalid dates fall back to today; no CSV download is provided from this page.
- **Fees, exemptions, OR & release:** set the barangay's own per-document fees and bilingual exemption reasons in **Barangay Settings → Fees, Exemptions & OR** (defaults are all documents free at PHP 0.00 with Free ticked; still editable, not hard-coded policy). Staff approve with the auto-filled fee, optional exemption waiver (PHP 0.00, no OR required), optional OR number (duplicate ORs warn but allow one OR across documents), and optional release-now; approved cards can update fee/OR/release with audit logging. No online payment is collected. Treasurer reconciliation CSV is date-ranged (max 366 days, 5,000-row cap), formula-safe, admin-only, logged, and warned as personal data. Apply the additive S5 migration via Database Upgrade before relying on fee/OR/release fields; on live, legacy approved rows were backfilled to Free (PHP 0.00) on 2026-12-24, and other older installs show "not recorded" until updated.
- **Retention:** set a retention schedule with the barangay for requests, logs, verification tombstones, rate-limit rows, exports, signatures, and backups. Settings → Retention & QR Validity accepts 0–3650 days (`0` = keep forever). Admin-only **Data Retention** (`staff/retention.php`) previews counts, requires typing `PURGE`, deletes in chunks, and logs the purge. Purging requests also removes their `certificate_edits` history; verified requests first get a minimal tombstone (code, document type, issue date, expiry, masked name, status, revoked date/reason) so old QR codes show Valid/Expired/Revoked/Replaced without resident PII. Log purges delete an old id prefix and store the last deleted hash as `audit_chain_anchor` so the remaining chain still verifies; tombstones and rate-limit rows have their own cleanup. Purged records cannot be restored from the app. Signature files referenced by issued certificates are kept with snapshots; do not delete them while certificates may be printed/verified. Write retention actions into barangay policy and apply the same rules to backups/exports.
- **Privacy notice:** publish/display a privacy notice explaining what is collected, why, who can access it, retention, and how to contact the barangay for data-subject requests.
- **Breach handling:** follow barangay and NPC procedures; preserve audit logs; notify affected individuals and the NPC when required.
- **Synthetic data:** use fake names/birthdates in screenshots, demos, testing, and capstone documentation. Test against a local/test database where possible.

## Security model summary

- Prepared statements for all database values; dynamic SQL fragments are fixed strings or cast integers.
- Output escaped with `h()`/`track_h()`; JS uses `textContent` except a sanitized server message; CSP restricts sources.
- CSRF token on every state-changing POST, checked with `hash_equals`; cookies `HttpOnly`, `Secure` under HTTPS, `SameSite=Lax`; session ID regenerated on login and password change.
- Session checks: strict mode, cookie-only, 30-minute idle timeout, 12-hour absolute timeout, account status and session version re-checked on every protected request.
- Passwords: bcrypt via `password_hash`, dummy verification for unknown users, rehash-on-login, strong minimum length, rate-limited login/password-change/tracking/submission.
- Account safety: last active admin cannot be disabled or demoted; admin cannot disable/reset self from admin page; admin add/reset forces password change.
- Headers: HTTPS redirect, HSTS, CSP, nosniff, frame options, referrer policy, permissions policy, COOP/CORP, no-store for HTML/PHP, and 7-day cache for versioned static assets. `.kilo` and `.git` metadata paths are denied; `staff/auth.php` returns 404 on direct access; `track.php` and `verify.php` send noindex and no-store.
- Rate limiting fails open if the database/storage fails (availability over strict blocking) while errors are logged; office status API fails to "Unavailable" rather than falsely "Open".
- Certificate verification: approved requests receive a 256-bit random verification code (64 hex chars), a Punong Barangay signatory snapshot, and a SHA-256 document fingerprint. New QR links add an HMAC-SHA256 signature using a server-side key generated once and preserved in settings; legacy unsigned QR links remain accepted, while a supplied signature must match. `verification_valid_days` (0 = never) sets `verification_expires_at` when a code is issued/re-issued; admins can revoke a QR code with a required reason from the dashboard; editing an approved certificate rotates the code and marks the old code Replaced. `verify.php` checks the HMAC signature and approved/tombstone record, shows only minimal validity data with masked name, returns a generic not-found page for invalid cases, sends `no-store`/`noindex`/`no-referrer` headers, and is rate-limited to 60 requests per 10 minutes per IP.
- Audit tamper-evidence: `logs` hash chain with transactional append lock; retention anchor; hash verification and head digest download in `staff/logs.php`/`staff/retention.php`. It detects in-app content changes and broken links, but a database administrator who can rewrite all rows and the anchor could still forge a self-consistent chain; store head digests off-site and restrict DB/admin access for stronger assurance.
- Signature uploads are admin-only, CSRF-protected, max 512 KB PNG/JPG/WebP, validated with `finfo` and `getimagesize`, stored under `staff/signatures/` with randomized names and a `.htaccess` that denies script files. Local uploads are gitignored and excluded from deploy zips/mirrors so server files are preserved. Approved requests snapshot the signature filename; replacing/removing the current signature keeps referenced old files and deletes only unreferenced ones.
- Sample certificate content and watermark remain until barangay authorization; settings/admin controls let officials update details without code edits.

## Known limitations / next work

- No email/SMS notifications; no public file uploads; no online payments; responsive web only.
- Certificate PDF snapshots are not stored; printing is browser print. The approved database record plus QR verification page is the source of truth.
- QR verification is a server-attested digital verification with a recorded signatory and tamper-evident document fingerprint; it is not a government-recognized PKI electronic signature or a cryptographically signed PDF. Verification requires internet access to the official verification domain. Changing the official domain later would invalidate printed QR codes.
- No automated MySQL integration tests in this repository; unit checks cover pure helpers and a SQLite-adapted smoke harness plus live/staging manual tests cover database flows.
- Inline JS/CSS requires `'unsafe-inline'` in CSP; externalizing scripts/styles and tightening CSP to nonces/hashes is future hardening.
- Document type/purpose/age lists are still duplicated between `index.html`, `api/submit-request.php`, dashboard labels, and certificate wording; white-label profile export/import covers barangay settings/branding but not the document catalog, so keep them in sync or refactor to a shared config in a future release.
- Session revocation via `session_version` invalidates other sessions on password/role/status changes; there is no per-device session list.
- Tracking page has no "claim stub reprint"; residents should save the reference/QR from submission.
