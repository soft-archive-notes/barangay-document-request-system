# Changelog

## Unreleased — low digital literacy accessibility (Phase 1 + Phase 2)

### Added
- `assets/portal.css` + `assets/portal.js`: shared bilingual label helpers, `Bilingual | English | Filipino` language switcher, and `A- / A+` text-size toggle saved in localStorage; focus-visible outlines and 320px-friendly layout.
- `index.html`: bilingual plain-language labels/hints, document and sex choice cards, "Which document do I need?" helper, 3-step form (Document → Details → Review & submit) with per-step validation, inline + summary errors, live age check, opt-in "Reuse my previous details on this device" with Clear button and shared-device warning, and a success screen with reference number, Copy, Track link, QR to the prefilled Track page, next steps, and printable paper claim stub.
- `track.php`: bilingual UI and text-size toggle, reference format example and input cleanup, "Where do I find my reference number?" help, opt-in "Remember on this device" with Forget button and shared-device warning, copy button, and help card with paper claim stub note.
- `config/requests.php`: shared document/purpose/age rules, validation, and request creation used by both the public API and staff walk-in form.
- `staff/new-request.php`: staff-assisted walk-in encoding form with consent confirmation; opens the printable claim stub after saving.
- `staff/claim-stub.php`: printable bilingual claim stub with reference, QR to the prefilled Track page, resident/document/status/office details, and instructions; reprintable from the dashboard.
- `flyer.php`: printable one-page bilingual "Paano Mag-request / How to Request" flyer with portal QR code.
- `docs/USABILITY_TEST.md`: Phase 3 usability test plan, observation checklist, and short Filipino/English feedback form.
- `staff/dashboard.php`: "+ New walk-in request", "Print flyer", and per-request "Print claim stub" links.

### Changed
- `api/submit-request.php`: now uses `config/requests.php` for validation and creation; same success response plus optional `errors` field on 422.
- `tests/unit.php`: added 10 checks for shared request validation and normalization.

## Unreleased — fixes for privacy consent and certificate edit verification

### Fixed
- `schema.sql` and `docs/MIGRATION.md`: added the missing `requests.consent_given_at` and `requests.privacy_notice_version` columns used by `api/submit-request.php`. Without them, submitting a request returned a 500 error on existing installs.
- `api/submit-request.php`: falls back to the original INSERT column list when the consent columns have not been migrated yet, so the public form keeps working before the migration is applied.
- `config/verification.php` + `staff/edit-certificate.php`: editing an approved certificate now forces a new verification code, invalidating the old QR code as intended and recording it in `certificate_edits`.
- `config/schema.php`: added `certificate_edits` to the allowed schema-inspection tables so `verify.php` can resolve replaced verification codes.

## Unreleased — digital-first certificate verification (QR, signatory, fingerprint)

### Added
- `verify.php`: public certificate verification page opened by the certificate QR code. For a valid code on an approved request it shows **Verified Digital Copy**, document title, reference, holder name, purpose, approval date, Punong Barangay signatory, short fingerprint, and full SHA-256 fingerprint. Pending, rejected, unknown, malformed, or wrongly typed codes all show the same generic not-found message. Includes `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, meta robots noindex, and per-IP rate limiting (60 requests per 10 minutes). Never shows address, birthdate, sex, contact details, or staff usernames.
- `config/verification.php`: verification code generation (256-bit random, 64 lowercase hex), canonical SHA-256 document fingerprint, 16-character short fingerprint, canonical QR URL helper using the `app_base_url` setting, document title labels, safe signature filename validation, and `verification_ensure_for_request()` lazy issuance for approved requests. Tolerates the pre-migration schema.
- `requests` columns: `verification_code CHAR(64) NULL` with unique index `uq_requests_verification`, `captain_signatory VARCHAR(120) NOT NULL DEFAULT ''`, `captain_signature_file VARCHAR(120) NOT NULL DEFAULT ''`, `cert_document_hash CHAR(64) NULL`.
- `staff/dashboard.php`: approving a request now issues/snapshots the verification code, Punong Barangay signatory, signature image filename, and document fingerprint (rejections/pending requests never receive verification fields).
- `staff/certificate.php`: renders a QR code block using the self-hosted `assets/vendor/qrcode.min.js` library, caption "DIGITALLY VERIFIED E-COPY", short fingerprint, canonical verification URL fallback, optional uploaded Punong Barangay signature image from the request snapshot, and signatory snapshot. Certificate issue date now follows the approval timestamp (fallback to today for legacy records). Legacy approved rows without these fields get them lazily when the certificate is opened; certificates still render without the QR block if the schema has not been migrated.
- `barangay_settings` keys: `app_base_url` (official HTTPS site URL used in QR codes) and `captain_signature_file` (randomized server-side signature image filename).
- `staff/settings.php`: Official site URL field (must be https://, no credentials/query/fragment, trailing slash stripped) and optional Punong Barangay signature upload (PNG/JPG/WebP up to 512 KB, validated with `finfo` + `getimagesize`, stored under `staff/signatures/` with a script-deny `.htaccess`, replace/remove support). Replacing or removing a signature keeps the old image file while any issued certificate still references it, so older certificates keep their original signature.
- `schema.sql`: verification columns and unique index for fresh installs.
- `staff/signatures/` is gitignored; `deploy.sh` excludes it so server-side signature uploads are preserved by FTP mirrors.
- Unit checks for verification codes, fingerprint determinism/tamper sensitivity/signatory/code changes, canonical URLs, signature filename validation, and HTTPS `app_base_url` validation.

### Changed
- `staff/certificate.php` uses the snapshotted Punong Barangay name and signature image on old certificates even after settings or the current signature are updated.
- Verification issuance uses compare-and-swap updates when snapshotting fields, so two concurrent first downloads of a legacy approved certificate cannot overwrite each other's verification code.
- Documentation updated (`README.md`, `docs/MIGRATION.md`, `docs/OPERATIONS.md`, `docs/TEST_PLAN.md`) for the new migration SQL, deployment files, privacy notes, and verification tests.

### Security notes
- Verification QR codes contain only the official HTTPS `verify.php?code=...` URL; personal data is not embedded in the QR.
- `app_base_url` should be set to the final official HTTPS domain before issuing live certificates; changing domains later would invalidate printed QR codes.
- The QR verification is a server-attested digital verification with a recorded signatory and tamper-evident document fingerprint; it is not a government-recognized PKI electronic signature or digitally signed PDF yet.
- No live deployment was performed. Apply the new migration statements before uploading the new files.

## Unreleased — account lifecycle, tracking, settings, and exports

### Added
- `staff/account.php`: logged-in staff can change their own password (current password + confirmation required). Policy: 10–72 bytes, not username, not common/repeated; rate-limited.
- Admin account actions on `staff/admin.php`: reset password (forces change at next login), disable/enable account, change role. Safeguards: no self-disable, no self-reset from admin page, last active admin cannot be disabled or demoted.
- Staff schema fields: `status`, `session_version`, `must_change_password`, `last_login_at`, `password_changed_at`.
- Per-request account validation in `staff/auth.php`: active status, `session_version`, current role, and forced password change are checked from the database on every staff page.
- Absolute session timeout (12 hours) in addition to 30-minute idle timeout. Logout and timeout now clear the session cookie with matching attributes.
- Authentication audit entries in `logs`: login success/failure/blocked/denied, logout, session expired/ended, password changed/reset, staff added/disabled/enabled/role changed.
- Login hardening: dummy hash verification for unknown usernames, `password_needs_rehash` upgrade, `last_login_at` update, fresh CSRF token after login.
- Public `track.php`: reference number + last name lookup, rate-limited per IP, shows minimal fields (document type, status, dates, staff remarks) and current office status.
- Staff remarks and processed-by/at fields on approve/reject in `staff/dashboard.php`; remarks are shown on the request card and public tracking page.
- Request filters preserved across approve/reject redirects; CSV export link for admins.
- Admin `staff/logs.php`: filter by username, action, request number, and date range; pagination; CSV export (max 5000 rows).
- Admin request CSV export in `staff/dashboard.php` (filtered by status/type, max 5000 rows, formula-injection safe).
- `config/schema.php`, `config/accounts.php`, `config/settings.php`, `config/export.php` helper modules.
- Admin `staff/settings.php`: edit barangay name/city/address/contacts/motto, officials, council members, and watermark toggle (default on; disabling requires explicit confirmation).
- `barangay_settings` table (auto-created if absent; also in `schema.sql`).
- Certificate now reads settings, prints the request reference number, and conditionally shows the `SAMPLE - NOT VALID` watermark.
- Public form links to Track Request and shows a tracking hint after successful submission.
- Extra security headers: `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`, `X-Permitted-Cross-Domain-Policies`.
- Unit checks for password policy, username rules, settings validation/watermark confirmation, and CSV formula safety.
- Documentation: `docs/MIGRATION.md`, `docs/OPERATIONS.md`, `docs/TEST_PLAN.md`.

### Changed
- `staff/login.php` uses a generic error message for disabled accounts and rate-limited/failed attempts; rehashes passwords when PHP's default algorithm changes.
- `staff/auth.php` `log_action()` now accepts an explicit actor/staff id for pre-login events and truncates long actions/references.
- `staff/certificate.php` uses settings with defaults matching the previous sample certificate so existing installs still render.
- `deploy.sh` excludes `docs/`, `.github/`, and `CHANGELOG.md` from uploads/deletes.

### Security notes
- New code tolerates the old schema where practical, but status/role revocation and forced password change need the new columns. Apply `docs/MIGRATION.md` before using those features in production.
- No live deployment was performed as part of this change set; it is committed locally and requires migration, backup, clean zip upload, and live verification.

## f039ebc — Hardening and fixes
- Hardened security headers/HTTPS, fixed office status handling, added schema and tests. See earlier session logs.
