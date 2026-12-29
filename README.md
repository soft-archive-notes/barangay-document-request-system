# Barangay Clearance Request System (Capstone Edition)

A focused PHP/MySQL portal for requesting **Barangay Clearance only**. Residents submit a clearance request, receive a reference number and QR claim stub, and can check the request's status online. Staff log in to review, approve or reject requests with remarks, print/save the Barangay Clearance, and update the office's public availability status.

This branch intentionally excludes the other six document types. The full multi-document system remains on the `main` branch.

## Features

- Public request form with client and server validation, unique `CLR-YYYYMMDD-XXXXXX` reference numbers, QR claim stub, and rate limiting. The API rejects any document type other than `clearance`.
- **Student capstone demo notice** on the public request form, Track a Request, verification placeholder, and all staff pages, with the explicit warning: "Student capstone project. Not an official government website. Demo only: use sample data. Do not enter real personal information." (English + Filipino). Public pages do not claim official government or official verification branding.
- Public **Track a Request** page (`track.php`) using reference number + last name. It shows only the document type, status, dates, and staff remarks.
- Live office availability (`open`, `limited`, `closed`) updated by staff and shown on the public pages.
- Staff login with per-username and per-IP rate limits, session hardening, idle and absolute timeouts, plus a **My Account** page for changing your own password.
- Admin page for adding staff, resetting temporary passwords, disabling/enabling accounts, and changing roles. The last active admin cannot be disabled or demoted.
- Staff dashboard with status filters, pagination, lookup by typed reference or scanned claim-stub QR code, approve/reject with an optional remark for the resident, and certificate printing.
- Admin-only activity log page with filters, pagination, and CSV export, plus admin-only request CSV export from the dashboard.
- Barangay Settings page (admin) for barangay details, officials, and the `SAMPLE - NOT VALID` watermark. Certificates read these settings and include the request reference number.
- Security headers, forced HTTPS on production, deny rules for config/backups, PDO prepared statements, output escaping, CSRF tokens, and session revocation after password/account changes.

## Coming soon (placeholders for now)

These areas are intentionally inert placeholders in this capstone release and require **no database migration or extra columns**:

- **Online QR certificate verification (`verify.php`):** the public page is a static "Coming soon" placeholder. It does not look up records or show personal data. Printed clearances do not include a verification QR code yet.
- **Document fingerprint:** not generated yet.
- **Punong Barangay signature image upload:** the Barangay Settings page shows a "Coming soon" placeholder instead of upload controls. Printed clearances use the Punong Barangay name entered in settings and no signature image.

The existing **claim-stub QR code** on the public request confirmation (which encodes just the reference number for staff lookup) is active and separate from future certificate verification.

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
5. In **Staff & Settings → Barangay Settings**, replace the sample officials and barangay details. Keep the `SAMPLE - NOT VALID` watermark until the barangay officially authorizes live clearances. Replace the logo files `staff/seal.png` and `staff/bagong.png` through File Manager or the deploy process.

## Reusing an existing database

No schema migration is required for verification or signature placeholders. Standard tables from current installations (`staff`, `requests` with remarks, `office_status`, `logs`, `rate_limits`, `barangay_settings`) work as-is. Non-clearance rows already in a reused database are left untouched but are hidden by this portal. See **[docs/MIGRATION.md](docs/MIGRATION.md)** for older-database notes and deployment order.

## Deployment

`deploy.sh` mirrors the project to a configured `REMOTE_DIR` using FTPS and verifies the server certificate. It is excluded from Git and requires explicit `FTP_HOST`, `FTP_USER`, and `REMOTE_DIR` values so the capstone cannot be pushed accidentally onto the main system's hosting account. It excludes local credentials, backups, tests, docs, schema files, and local uploads. The password is read from `$HOME/.infinityfree_ftp_pass` or prompted.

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
- Staff pages send `Cache-Control: no-store`. The public tracking page is rate-limited and returns only minimal, non-sensitive fields. The `verify.php` placeholder is static, sends `no-store` / `noindex` / `no-referrer` headers, and never reads or displays personal data.
- CSRF tokens are required on every state-changing POST. Do not add state-changing GET endpoints.
- If you use another CDN or external script, update the Content-Security-Policy in `.htaccess` and add SRI attributes. Prefer self-hosted files.

## Checks

Run the local checks before deploying:

```bash
./tests/run.sh
```

The script lints all PHP files, syntax-checks the vendored JavaScript when Node.js is available, and runs unit checks for rate-limit IP handling, office-status normalization, password policy, username validation, settings validation and watermark confirmation, CSV formula-injection protection, Barangay Clearance scope configuration, and inert placeholder guarantees (no verification columns in `schema.sql`, no lookup in `verify.php`).

See **[docs/TEST_PLAN.md](docs/TEST_PLAN.md)** for the manual test cases to run on a staging/local database before going live. See **[docs/OPERATIONS.md](docs/OPERATIONS.md)** for backups, privacy, retention, and incident checklists.
