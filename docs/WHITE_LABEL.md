# White-Label Setup Guide

This portal is designed so another barangay can stand up its own branded copy without editing PHP, HTML, or CSS. Branding and public configuration live in **Barangay Settings** and **Profile & Branding**, while the QR signing key, audit anchor, resident records, staff accounts, and signature/logo files stay on each server.

## What a profile JSON contains

Admin **Profile & Branding → Export Barangay Profile** downloads a JSON file with:

- `format`: `barangay-portal-profile`
- `version`: `1`
- `generated_at`: ISO timestamp
- `settings`: public barangay configuration:
  - barangay name, city, address line, contact numbers, motto
  - Punong Barangay, SK Chairman, Secretary, Treasurer, council members
  - official site URL used in certificate QR codes
  - privacy notice version and effective date, survey/feedback link
  - per-document processing-time targets, office workdays, holiday closures
  - QR validity, request/log/verification retention windows
  - watermark mode (`1` = sample watermark on)

It **never** includes:

- `verification_hmac_key` (QR signing secret)
- `audit_chain_anchor` (internal audit-chain value)
- `captain_signature_file` (server-side signature filename)
- `last_backup_at` (internal backup reminder timestamp)
- staff accounts, password hashes, resident requests, certificate edit history, logs, verification tombstones, rate limits, or office status
- image files (`staff/seal.png`, `staff/bagong.png`, `staff/signatures/*`)

Keep profile JSON free of personal data. It is safe to reuse across fresh installs of the same portal version, but old QR codes from the source install will **not** verify on the target install because each server keeps its own signing key and resident database.

## Same-day setup checklist for a new barangay

1. **Prepare hosting and database**
   - Create a MySQL/MariaDB database and import `schema.sql` (fresh install).
   - Copy `config/database.example.php` to `config/database.php` and enter the new host/database/user/password.
   - Create the first admin account using the instructions in `README.md` (password hash inserted into `staff` with role `admin`).
2. **Deploy the application**
   - Upload the application over HTTPS, excluding `.git`, `tests`, `docs`, `deploy.sh`, `*.sql`, and `config/database.php` from version control/packages.
   - Make sure `config/database.php` exists on the server and is not web-readable.
   - Confirm `staff/` is writable if you plan to upload the seal, logo, and signature from the browser.
3. **Log in as admin and import the profile**
   - Open **Staff & Settings → Profile & Branding**.
   - Under **Import Barangay Profile**, choose an exported profile JSON file or paste its contents, then confirm the import.
   - A complete profile replaces the public fields listed above. Missing fields in a partial profile fall back to the sample defaults in `config/settings.php`.
   - If the profile disables the `SAMPLE - NOT VALID` watermark, the import keeps that setting; only import profiles you trust and confirm the barangay has authorized live certificates.
   - Importing keeps the target server's QR signing key, audit anchor, current signature filename, backup timestamp, staff accounts, requests, logs, and image files.
4. **Set the official site URL**
   - Open **Barangay Settings** and verify/set **Official site URL** to this installation's final `https://...` address before issuing live certificates. QR codes print this domain.
   - Check barangay name, city, address line, contacts, motto, officials, council members, processing targets, workdays, holidays, privacy notice metadata, survey link, retention windows, QR validity, and watermark mode.
5. **Upload branding files**
   - In **Profile & Branding → Certificate Images**, upload:
     - Barangay seal (left): valid PNG, ≤1 MB, 10–3000 px per side, saved as `staff/seal.png`.
     - Secondary logo (right): valid PNG, ≤1 MB, 10–3000 px per side, saved as `staff/bagong.png`.
   - In **Barangay Settings → Certificate Verification & Signature**, upload the Punong Barangay signature image (PNG/JPG/WebP, ≤512 KB), stored under `staff/signatures/` with a randomized filename.
   - Certificate and edit-preview image URLs include a `?v=<mtime>-<hash>` suffix, so replacing an image immediately busts browser caches.
6. **Review privacy and retention**
   - Confirm the published privacy notice (version/effective date) reflects this barangay's contact and retention rules.
   - Set request/log/tombstone retention days deliberately (`0` = keep forever). Purging is permanent; download a backup first.
7. **Test before live issuance**
   - Keep `SAMPLE - NOT VALID` enabled during testing.
   - Submit or encode a test walk-in request, approve it, open/print the certificate, and confirm:
     - seal and secondary logo render (no broken images or placeholder circles)
     - address prints exactly once and short addresses get barangay/city appended
     - QR is large enough to scan from the printed page and points to `https://<official-site>/verify.php?code=...&sig=...`
     - verification page shows Valid/Expired/Revoked/Replaced with masked name only
     - **Daily Release Log** prints the approved request for today on one A4 page with signature lines
     - **Backup & Continuity** downloads a `.sql.gz` (or `.sql`) dump
   - Remove test requests and test data before real use (or use a staging database).
8. **Only after barangay authorization**
   - Uncheck the `SAMPLE - NOT VALID` watermark and confirm the authorization checkbox in **Barangay Settings**.
   - Download and store the first live backup outside the web root.

## Exporting a profile from an existing barangay

1. Log in as admin and open **Profile & Branding**.
2. Click **Download profile JSON**. The response is `application/json` with `Cache-Control: no-store` and is logged in the activity log.
3. Store the file with your setup documentation (no secrets or resident data are inside).

## Import validation and safety

- Maximum profile size: 100 KB.
- Must be valid JSON with `format: "barangay-portal-profile"` and `version: 1`.
- Values are validated with the same rules as the **Barangay Settings** form (required fields, URL checks, workdays/holidays, processing-day bounds, retention/validity bounds, council member limits, watermark confirmation handling).
- Unknown or internal keys in a profile are ignored. Internal settings are never overwritten by import.
- Import and export are admin-only, CSRF-protected, and logged.

## Current white-label scope and limitations

- Branding/config refactor covers barangay identity, officials, contacts, processing targets, office closures, privacy notice metadata, survey link, retention, QR validity, watermark, and certificate seal/logo/signature uploads.
- The document catalog, purpose lists, minimum ages, and certificate wording remain in code (`config/requests.php`, `config/verification.php`, `config/certificate_render.php`, `index.html`) — adding entirely new document types still requires a code change.
- Weekly office hours are not configurable yet (workdays + holiday closures are supported).
- Fee/exemption/OR fields remain deferred pending barangay treasurer policy decisions; profile JSON only includes settings that exist.
- Profile JSON does not include server files; always upload seal, logo, and signature images separately on the target.
- Existing deployments can apply the current code without a new database migration; new settings keys (`last_backup_at`) are stored lazily in `barangay_settings` like other settings.

## Troubleshooting

- **Profile import error**: confirm the file was exported from this portal version and is under 100 KB; check the error message for the specific invalid field.
- **Watermark turned off after import**: re-enable it in **Barangay Settings** unless the barangay has authorized live certificates.
- **Broken logo after replacing**: hard-refresh the certificate page; URLs include cache-busting versions automatically.
- **Seal/logo upload fails**: confirm the file is a real PNG (not renamed JPG), ≤1 MB, dimensions 10–3000 px, and that `staff/` is writable on the server.
- **QR still too small on print**: print the certificate at 100% scale (not "fit to page"); the QR box is `1.55in` including a white quiet zone and renders on a 600 px canvas.
