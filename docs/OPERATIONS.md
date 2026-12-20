# Operations, Backup, Privacy, and Security Checklist

## Backups

- **When:** before every deploy or schema change, after any bulk data change, and at least weekly during active use.
- **What:** MySQL database export (SQL) and, less often, a copy of the current application files (excluding secrets if stored in a shared location).
- **Where:** outside `htdocs` and not publicly reachable. Keep local backups encrypted or access-controlled. Do not commit database dumps, `.env`, FTP passwords, or `config/database.php`.
- **Restore test:** periodically import a backup into a test database and confirm staff/login/requests load. An untested backup is not a verified backup.
- **Retention:** decide with the barangay how long clearance request records and activity logs are kept. Personal data in backups follows the same retention and access rules as live data. Delete expired exports/backups securely.

## Opening phpMyAdmin / exporting the database (InfinityFree)

If phpMyAdmin shows **"Your phpMyAdmin session has ended"**, the login token has expired or the page was opened from a stale link. Close the tab, sign in to the InfinityFree client area, open the hosting account → **MySQL Databases**, and click the phpMyAdmin button there again. Directly revisiting `php-myadmin.net` will not work because the session is tied to the control panel. Use desktop mode if the mobile page fails to load, then select the database → **Export** → **Quick** → **Go** to download the `.sql` file. Do not store the export in `htdocs`.

No database export or migration is needed just to deploy the capstone's placeholder features.

## Deployment checklist (separate capstone hosting)

1. Run `./tests/run.sh` locally; all checks pass.
2. Use a separate database and hosting folder/subdomain for the capstone; never point it at the main system's live database.
3. Back up the database before deploying. Apply only the additive SQL in `MIGRATION.md` if reusing a much older database; a current standard database needs no migration. Import `schema.sql` on a fresh database.
4. Build a clean zip with no secrets, tests, docs, backups, local uploads, or top-level `htdocs/` folder:
   ```bash
   rm -f ~/storage/shared/Download/barangay-clearance-deploy.zip
   zip -rq ~/storage/shared/Download/barangay-clearance-deploy.zip . \
     -x '.git/*' '.gitignore' 'deploy.sh' 'config/database.php' 'tests/*' 'docs/*' \
        'README.md' 'CHANGELOG.md' '.github/*' 'staff/signatures/*' \
        '*.bak' '*.save' '*.sql' '*.zip' '*.log' 'error_log' \
        'staff/seal.png' 'staff/bagong.png'
   unzip -l ~/storage/shared/Download/barangay-clearance-deploy.zip
   ```
   `schema.sql` is intentionally excluded from uploads; keep it in the repository as the schema source and apply it through phpMyAdmin. Do not include `deploy.sh`, `tests/`, `docs/`, backups, or local uploads. `index.html`, `track.php`, `verify.php`, `api/`, `assets/`, `config/` (including `document.php`), and `staff/` PHP files must be included.
5. Upload/extract inside `htdocs` (not the account root and not nested).
6. Verify server files: `.htaccess` (hidden files visible), `index.html`, `track.php`, `verify.php`, `api/`, `assets/`, `config/.htaccess`, `config/document.php`, `config/office.php`, `config/ratelimit.php`, `config/accounts.php`, `config/schema.php`, `config/settings.php`, `config/export.php`, `config/database.php` (kept), `staff/seal.png`, and `staff/bagong.png`.
7. Delete the zip from the server.
8. Log in as admin and review **Barangay Settings** (barangay details, officials, watermark). The verification/signature section should show the **Coming soon** placeholder; there is no site URL field or signature upload yet.
9. Test live in incognito over HTTPS: public status, submit clearance, tracking page, staff login, office status update, claim-stub QR lookup, approve with remark, certificate print (settings + watermark + reference, no verification QR/signature yet), placeholder verification page, admin add/reset/disable/role, logs filter/export, CSV export, logout, timeout.
10. Confirm sensitive URLs return 403 (`/config/database.php`, `/.git/config`, `*.sql`), and response headers include CSP, HSTS, nosniff, frame options, COOP/CORP.
11. Commit and push repository changes only if approved; keep the working tree clean.

## Credentials and incident response

- Rotate the FTP password if it appears in terminal output, screenshots, chat, or logs. Update `~/.infinityfree_ftp_pass` (`chmod 600`) and test.
- Rotate the database password if exposed; update `config/database.php` on the server and locally; never print it.
- If a staff account is suspected compromised: log in as admin, **Disable** the account (ends sessions), reset the password if needed, review **Activity Log**, and check recent request/settings changes.
- If a device/session is lost: change your own password in **My Account**; `session_version` invalidates other sessions for that account. Log out on shared devices.
- Never paste secrets into docs, Git, chat, or screenshots. Do not commit `config/database.php`.

## Data privacy (RA 10173 / Data Privacy Act)

- **Collect only what is needed:** name, sex, birthdate, address, clearance purpose, details, status, remarks, processed-by/at. Avoid adding ID numbers/photos unless officially required and approved.
- **Access:** authenticated staff/admin only for personal data; public tracking requires reference + last name and returns only document type, status, dates, and remarks.
- **Verification placeholder:** `verify.php` is a static "Coming soon" page. It does not read the database, accept lookup codes, or display any personal data. Printed clearances do not include a verification QR code yet.
- **Claim-stub QR:** the QR on the submission confirmation encodes only the request reference number (for staff lookup); it contains no personal data.
- **Logging:** logs contain staff username, action, optional request reference, and timestamp. Do not log passwords, hashes, full session IDs, or unnecessary personal data. Failed-login logs include the attempted username (admin-visible only) and no password.
- **Exports:** request and log CSV exports are admin-only, formula-injection safe, and can contain personal data. Store securely, limit access, and delete when no longer needed. The UI warns before export.
- **Retention:** set a retention schedule for clearance requests, logs, rate-limit rows, exports, and backups. Rate-limit rows older than one day are removed probabilistically; logs/requests are retained until manually purged or archived according to barangay policy.
- **Privacy notice:** publish/display a privacy notice explaining what is collected, why, who can access it, retention, and how to contact the barangay for data-subject requests.
- **Breach handling:** follow barangay and NPC procedures; preserve audit logs; notify affected individuals and the NPC when required.
- **Synthetic data:** use fake names/birthdates in screenshots, demos, testing, and capstone documentation. Test against a local/test database where possible.

## Security model summary

- Prepared statements for all database values; dynamic SQL fragments are fixed strings or cast integers.
- Output escaped with `h()`/`track_h()`; JS uses `textContent` except sanitized server messages; CSP restricts sources.
- CSRF token on every state-changing POST, checked with `hash_equals`; cookies `HttpOnly`, `Secure` under HTTPS, `SameSite=Lax`; session ID regenerated on login and password change.
- Session checks: strict mode, cookie-only, 30-minute idle timeout, 12-hour absolute timeout, account status and session version re-checked on every protected request.
- Passwords: bcrypt via `password_hash`, dummy verification for unknown users, rehash-on-login, strong minimum length, rate-limited login/password-change/tracking/submission.
- Account safety: last active admin cannot be disabled or demoted; admin cannot disable/reset self from the admin page; admin add/reset forces password change.
- Headers: HTTPS redirect, HSTS, CSP, nosniff, frame options, referrer policy, permissions policy, COOP/CORP.
- Rate limiting fails open if the database/storage fails (availability over strict blocking) while errors are logged; office status API fails to "Unavailable" rather than falsely "Open".
- Placeholder features: `verify.php` is static and sends `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, and `Referrer-Policy: no-referrer`. No verification codes, fingerprints, or signature uploads are stored or accepted in this release.
- Sample certificate content and watermark remain until barangay authorization; settings/admin controls let officials update details without code edits.

## Known limitations / next work

- **Single-document scope:** only Barangay Clearance is supported here; the other six document types live on the `main` branch. Non-clearance rows in a reused database are hidden and untouched.
- **Placeholders:** QR certificate verification, document fingerprints, and Punong Barangay signature uploads are planned for a future release and are not active yet.
- No email/SMS notifications; no public file uploads; no online payments; responsive web only.
- Certificate PDF snapshots are not stored; printing is browser print. The approved database record is currently the source of truth.
- No automated MySQL integration tests in this repository; unit checks cover pure helpers, and local SQLite-adapted smoke tests plus live/staging manual tests cover database flows.
- Inline JS/CSS requires `'unsafe-inline'` in CSP; externalizing scripts/styles and tightening CSP to nonces/hashes is future hardening.
- Clearance purposes and age are defined in `config/document.php` for server code, while `index.html` statically mirrors the purpose options for the browser; keep them in sync or generate them from one endpoint in a future release.
- Session revocation via `session_version` invalidates other sessions on password/role/status changes; there is no per-device session list.
- Tracking page has no "claim stub reprint"; residents should save the reference/QR from submission.
- Future verification/signature features will require a planned schema migration and updated security review; they are intentionally omitted here so no migration is needed now.
