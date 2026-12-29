# Changelog

## Capstone demo notice fix

- Added the bilingual student-capstone/demo notice to the public request form, Track a Request, verification placeholder, and staff pages, matching the main portal's warning: not an official government website, demo only, use sample data, do not enter real personal information.
- Replaced misleading public branding: `Republic of the Philippines • Barangay Service` → `Student Capstone Project • Barangay Service (Demo)`, and `Official Certificate Verification` → `Certificate Verification — Student Demo`.
- Added a demo-only hint under the request submit button and an explicit "student capstone project, not an official government website" line in the About This Portal card.
- Added unit checks ensuring the notice is present on every public-facing page and no official branding remains on the request/verify pages.

## Capstone release — Barangay Clearance only

### Scope
- The portal is stripped to **Barangay Clearance only**; the other six document types are not present in the form, API, dashboard, tracking page, certificate wording, or settings.
- Central scope helpers live in `config/document.php` (type `clearance`, title, certificate heading, minimum age 18, and clearance purposes).
- Public form shows Barangay Clearance as a fixed document and requires a clearance purpose; the API rejects any other posted document type with HTTP 422.
- Request references use `CLR-YYYYMMDD-XXXXXX` format on submission, tracking, dashboard lookup, and logs.
- Dashboard, tracking, and certificate pages only read `document_type = 'clearance'` rows, so records belonging to other document types in a reused database stay hidden and untouched.

### Placeholder features (Coming soon)
- **Online QR certificate verification** is a placeholder for now: `verify.php` is a static "Coming soon" page with `no-store`, `noindex`, and `no-referrer` headers. It performs no database lookup and displays no personal data.
- **Document fingerprints** are not generated yet.
- **Punong Barangay signature upload** is a placeholder in **Barangay Settings**. The page explains that QR verification, fingerprints, and signature uploads are planned, and provides no upload controls.
- **No database migration is required:** `schema.sql` has no verification/signature snapshot columns; approved clearances only store the standard request fields. The previous verification implementation was removed from this branch.
- Printed **Barangay Clearances** show the Punong Barangay name from settings, with no certificate QR block or signature image yet. The claim-stub QR on submission remains active for staff lookup by reference number.

### Existing features kept
- Public request submission, validation, rate limiting, reference generation, and claim-stub QR.
- Public tracking page with minimal status/remark display and rate limiting.
- Office availability status and admin/staff account lifecycle, session timeouts, CSRF protection, activity log, and CSV exports.
- Admin Barangay Settings for barangay details, officials, and `SAMPLE - NOT VALID` watermark; certificate printing with the configured details and reference number.
- Docs and tests rewritten for the clearance-only scope and placeholders: `README.md`, `docs/TEST_PLAN.md`, `docs/MIGRATION.md`, and `docs/OPERATIONS.md`.
- No live deployment or migration was performed as part of these commits.
