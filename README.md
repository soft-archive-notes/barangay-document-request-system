# Barangay Clearance Request System (Capstone Edition)

A focused PHP/MySQL portal for requesting **Barangay Clearance only**. Residents submit a clearance request, receive a reference number and QR claim stub, and can check the request's status online. Staff log in to review, approve or reject requests with remarks, print/save the Barangay Clearance, and update the office's public availability status.

This branch intentionally excludes the other six document types. The full multi-document system remains on the `main` branch.

## Features

- Public request form with client and server validation, unique `CLR-YYYYMMDD-XXXXXX` reference numbers, QR claim stub, and rate limiting. The API rejects any document type other than `clearance`.
- Public **Track a Request** page (`track.php`) using reference number + last name. It shows only the document type, status, dates, and staff remarks.
- Live office availability (`open`, `limited`, `closed`) updated by staff and shown on the public pages.
- Staff login with per-username and per-IP rate limits, session hardening, idle and absolute timeouts, plus a **My Account** page for changing your own password.
- Admin page for adding staff, resetting temporary passwords, disabling/enabling accounts, and changing roles. The last active admin cannot be disabled or demoted.
- Staff dashboard with status filters, pagination, lookup by typed reference or QR scan, approve/reject with an optional remark for the resident, and certificate printing.
- **Digital-first certificate verification:** every approved Barangay Clearance gets a QR code linking to the public `verify.php` page. The clearance is issued under the Punong Barangay's name (snapshotted at approval) and carries a SHA-256 document fingerprint that must match the verification page. The page shows only verification details (no address, birthdate, sex, or contact details), is rate-limited, and sends `no-store` / `noindex` headers.
- Admin-only activity log page with filters, pagination, and CSV export, plus admin-only request CSV export from the dashboard.
- Barangay Settings page (admin) for barangay details, officials, official site URL used in QR codes, optional Punong Barangay signature image, and the `SAMPLE - NOT VALID` watermark. Certificates read these settings and include the request reference number.
- Security headers, forced HTTPS on production, deny rules for config/backups, PDO prepared statements, output escaping, CSRF tokens, and session revocation after password/account changes.

## Requirements

- PHP 8.1 or newer with PDO MySQL and mbstring
- MySQL or MariaDB
- HTTPS (required for secure session cookies and camera-based QR scanning)

## Setup (fresh install — recommended)

Use a **separate database and hosting folder/subdomain** for the capstone. Never point it at the main system's live database.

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
5. In **Staff & Settings → Barangay Settings**, replace the sample officials and barangay details. Set the **Official site URL** to the final HTTPS address before issuing live clearances (QR codes point to it). Optionally upload a Punong Barangay signature image (PNG/JPG/WebP up to 512 KB). Replace the logo files `staff/seal.png` and `staff/bagong.png` through File Manager or the deploy process. Keep the `SAMPLE - NOT VALID` watermark until the barangay officially authorizes live clearances.

## Certificate verification

Approved Barangay Clearance requests receive a random 64-character verification code, snapshots of the Punong Barangay signatory name and signature image, and a SHA-256 document fingerprint. The certificate prints a QR code for `https://<official-site>/verify.php?code=...`, the short fingerprint, the signatory's name, and the snapshotted signature image. Scanning the QR opens the verification page:

- Approved clearance record + valid code: shows **Verified Digital Copy**, document title, reference, holder name, purpose, approval date, signatory, and fingerprint. If the certificate watermark is enabled, a sample notice is shown too.
- Pending, rejected, unknown, malformed, or non-clearance codes: all return the same generic **"No matching approved certificate found."** message with no personal data.
- Changing the certificate text (name, purpose, date, signatory) changes the fingerprint, so it no longer matches the verification page. The signatory is snapshotted at approval, so later settings edits do not alter old certificates.

Existing approved clearance requests are issued these fields (including the then-current signatory and signature image) the first time their certificate is opened after migration. Later changes to the Punong Barangay settings or signature image do not alter already-issued certificates. Uploaded signature images live in `staff/signatures/` (ignored by Git/deploy; preserved on the server like the logo files), and old image files are kept while any issued certificate references them.

## Reusing an existing database

If you are reusing an older database instead of a fresh install, see **[docs/MIGRATION.md](docs/MIGRATION.md)** for the additive SQL, backup steps, and post-migration checks. Non-clearance rows already in that database are left untouched but are hidden from this portal.

## Deployment

`deploy.sh` mirrors the project to a configured `REMOTE_DIR` using FTPS and verifies the server certificate. It is excluded from Git and requires explicit `FTP_HOST`, `FTP_USER`, and `REMOTE_DIR` values so the capstone cannot be pushed accidentally onto the main system's hosting account. It excludes local credentials, backups, tests, docs, schema files, and local signature uploads. The password is read from `$HOME/.infinityfree_ftp_pass` or prompted.

The deploy script preserves `config/database.php` and the server-side certificate images `staff/seal.png` and `staff/bagong.png` because they are excluded from the mirror. Review a dry run first:

```bash
DRY_RUN=1 FTP_HOST=... FTP_USER=... REMOTE_DIR=... ./deploy.sh
```

Manual zip deploys must not include a top-level `htdocs/` folder and must be extracted inside `htdocs`. See `docs/OPERATIONS.md`.

## Security notes

- Change the database and FTP passwords after any exposure, and keep `config/database.php` and `$HOME/.infinityfree_ftp_pass` at mode `600`.
- Root `.htaccess` redirects to HTTPS, blocks backup/Git file extensions, and adds security headers (CSP, HSTS, COOP, CORP, nosniff, frame options).
- Login and submission rate limits trust proxy headers only from Cloudflare's published IP ranges or from proxies listed in the `RL_TRUSTED_PROXIES` environment variable (comma-separated IPs/CIDRs).
- Passwords use `password_hash`/`password_verify`; new passwords must be at least 10 characters and at most 72 bytes. Unknown usernames are verified against a dummy hash to reduce timing differences.
- Changing a password, resetting a password, disabling an account, or changing a role increments `session_version`, so existing sessions are rejected on their next request. Role and active status are also re-read from the database on every staff page request.
- Staff pages send `Cache-Control: no-store`. The public tracking page is rate-limited and returns only minimal, non-sensitive fields. `verify.php` accepts only 64-character hex verification codes, is rate-limited per IP, returns a generic not-found page for every invalid case, and never shows address, birthdate, sex, contact details, or staff usernames.
- Signature uploads are admin-only, CSRF-protected, limited to PNG/JPG/WebP up to 512 KB, verified with `finfo` and `getimagesize`, saved with random filenames under `staff/signatures/`, and that folder denies script execution. Local signature files are not committed or included in deployment zips.
- CSRF tokens are required on every state-changing POST. Do not add state-changing GET endpoints.
- If you use another CDN or external script, update the Content-Security-Policy in `.htaccess` and add SRI attributes. Prefer self-hosted files.

## Checks

Run the local checks before deploying:

```bash
./tests/run.sh
```

The script lints all PHP files, syntax-checks the vendored JavaScript when Node.js is available, and runs unit checks for rate-limit IP handling, office-status normalization, password policy, username validation, settings validation (including HTTPS site URL), CSV formula-injection protection, Barangay Clearance scope configuration, and certificate verification helpers (code format, fingerprint changes, canonical URL, signature filename rules).

See **[docs/TEST_PLAN.md](docs/TEST_PLAN.md)** for the manual test cases to run on a staging/local database before going live. See **[docs/OPERATIONS.md](docs/OPERATIONS.md)** for backups, privacy, retention, and incident checklists.
