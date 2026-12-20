# Changelog

## Capstone release — Barangay Clearance only

### Scope
- The portal is stripped to **Barangay Clearance only**; the other six document types are not present in the form, API, dashboard, tracking page, certificate wording, or verification titles.
- Central scope helpers live in `config/document.php` (type `clearance`, title, certificate heading, minimum age 18, and clearance purposes).
- Public form shows Barangay Clearance as a fixed document and requires a clearance purpose; the API rejects any other posted document type with HTTP 422.
- Request references use the `CLR-YYYYMMDD-XXXXXX` format on submission, tracking, and dashboard lookup.
- Dashboard, tracking, certificate, verification, and lazy verification issuance only read `document_type = 'clearance'` rows, so records belonging to other document types in a reused database stay hidden and untouched.

### Digital-first certificate verification
- `verify.php`: public verification page opened by the clearance QR code. For a valid code on an approved clearance it shows **Verified Digital Copy**, document title, reference, holder name, purpose, approval date, Punong Barangay signatory, short fingerprint, and full SHA-256 fingerprint. Pending, rejected, unknown, malformed, or non-clearance codes all show the same generic not-found message. Sends `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, and `Referrer-Policy: no-referrer`, and is rate-limited per IP.
- `config/verification.php`: 256-bit random verification codes (64 lowercase hex), canonical SHA-256 document fingerprint, 16-character short fingerprint, canonical QR URL helper using the `app_base_url` setting, signature filename validation, and concurrency-safe lazy issuance for approved clearance rows. Tolerates the pre-migration schema.
- `requests` columns: `verification_code CHAR(64) NULL` with unique index `uq_requests_verification`, `captain_signatory VARCHAR(120) NOT NULL DEFAULT ''`, `captain_signature_file VARCHAR(120) NOT NULL DEFAULT ''`, `cert_document_hash CHAR(64) NULL`.
- `staff/dashboard.php`: approving a clearance issues/snapshots the verification code, Punong Barangay signatory, signature filename, and document fingerprint. Rejections and pending rows never receive verification fields.
- `staff/certificate.php`: prints the `BARANGAY CLEARANCE` title and clearance wording with a QR block using self-hosted `assets/vendor/qrcode.min.js`, short fingerprint, canonical verification URL, snapshotted signatory and signature image. Issue date follows the approval timestamp (falling back to today). Legacy approved rows get fields lazily; if the schema has not been migrated the certificate renders without the QR block.
- `barangay_settings` keys: `app_base_url` (official HTTPS site URL for QR codes) and `captain_signature_file` (randomized server-side signature image filename).
- `staff/settings.php`: Official site URL field (HTTPS only, no credentials/query/fragment, trailing slash stripped) and optional Punong Barangay signature upload (PNG/JPG/WebP up to 512 KB, validated with `finfo` and `getimagesize`, stored under `staff/signatures/` with a script-deny `.htaccess`, replace/remove support). Replacing or removing a signature keeps old image files while any issued certificate references them.
- `staff/signatures/` is gitignored and excluded from deploy uploads so server-side signature uploads are preserved.

### Security and privacy
- Signature uploads are admin-only and CSRF-protected.
- Verification issuance uses compare-and-swap updates so concurrent first downloads of a legacy certificate cannot overwrite each other's code.
- Verification QR codes contain only the official HTTPS `verify.php?code=...` URL; no personal data is embedded.
- QR verification is a server-attested digital verification with a recorded signatory and tamper-evident document fingerprint. It is not a government-recognized PKI electronic signature or a digitally signed PDF yet.
- `app_base_url` should be set to the final official HTTPS domain before issuing live clearances; changing domains later would invalidate printed QR codes.

### Tests and docs
- Unit checks cover clearance scope helpers, verification codes, fingerprint determinism and tamper sensitivity, canonical URLs, signature filename validation, and HTTPS `app_base_url` validation.
- Documentation rewritten for the capstone: `README.md`, `docs/TEST_PLAN.md`, `docs/MIGRATION.md`, and `docs/OPERATIONS.md`.
- No live deployment or migration was performed as part of these commits.
