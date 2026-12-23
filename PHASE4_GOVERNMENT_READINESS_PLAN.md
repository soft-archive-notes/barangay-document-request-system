# Phase 4 — Government Readiness & Grant Features (PROPOSED — not approved yet)

Status: **Proposed** (2026-12-22). Planning only; no code or migrations yet.
Goal: make the pair pitch-ready to an LGU/barangay and grant reviewers by
covering compliance, anti-fraud verification, measurable impact, transparent
fees, replication, and continuity — without adding online payments, SMS, or
resident-facing PII exposure.

## Baseline already in place
- `barangay_settings` + `staff/settings.php`: barangay name, city, address,
  contact numbers, motto, officials, watermark, official site URL, Punong
  Barangay signature upload.
- `requests.consent_given_at` + `privacy_notice_version` (consent currently on
  step 3), `privacy.php`.
- `verify.php` + `config/verification.php`: QR lookup by random 256-bit code,
  document fingerprint, replaced-code handling. Currently shows full name,
  purpose, signatory, and full SHA-256; no expiry or revocation.
- `logs` table + `staff/logs.php` + CSV exports: staff actions are logged, but
  the table is not tamper-evident and some read/print actions are not covered.
- Request CSV export (admin-only, formula-safe), walk-in encoding + claim stub,
  flyer, paper fallback, accessibility Phase 1 + Phase 2.
- Capstone branch (`capstone-clearance`): clearance-only pilot, intentionally
  no privacy/edit/verify features yet.

## Main Portal (`kilo-work`) — Phase 4 plan

### 4A. Compliance, retention, and tamper-evident audit (highest priority)
1. **Consent on step 1 + versioned privacy notice**
   - Move/duplicate the bilingual privacy consent checkbox to the end of
     step 1 (before personal details), keep the review reminder, and keep the
     existing `consent` API field + server validation.
   - Make the privacy notice version/date configurable (`privacy_notice_version`
     in settings), show it on `privacy.php`, and store that version with each
     request instead of hard-coded `"1.0"`.
   - Acceptance: cannot reach step 2 without consent; privacy page shows
     version/date/retention; server still rejects missing consent.
2. **Retention + purge controls**
   - Settings: `request_retention_days`, `log_retention_days`,
     `verification_retention_days` (barangay decides; show warnings).
   - Admin-only `staff/retention.php`: preview counts/date ranges, typed
     confirmation + CSRF, chunked deletion, log the purge action.
   - Add a minimal **verification tombstone** table (`code`, document type,
     issue date, masked name, status, expiry, revoked date/reason) created on
     issue/approval. Purging old requests deletes resident PII while keeping
     the public QR check able to return Expired/Revoked instead of breaking.
   - Rate-limit row cleanup; optional token-protected maintenance endpoint
     (`api/maintenance.php`) for an external cron if hosting provides one.
   - Never purge signature files still referenced by a valid certificate.
   - Acceptance: dry-run preview, confirmation, audit entry, tombstone still
     verifies/expires correctly after purge, backups/retention documented in
     `docs/OPERATIONS.md`.
3. **Tamper-evident audit log**
   - Extend `logs` with `prev_hash` + `entry_hash` (SHA-256 hash chain over
     id, staff, action, request reference, timestamp, previous hash).
   - Log staff views/prints/reprints/exports/settings/status changes/revocations
     in addition to existing actions; never log passwords or full resident data.
   - `staff/logs.php`: show chain integrity status + verify action; keep CSV
     export and add "download current head digest" for off-site anchoring.
   - Optional DB trigger/permissions note for shared hosting; hash chain is the
     baseline guarantee.
4. **Processing-time targets (Citizen's Charter)**
   - Settings per document type: processing days + working-day calendar
     (weekday schedule + holiday closures).
   - Show "Target release: within X working day(s)" and computed target date on
     success screen, Track page, claim stub, and staff dashboard; highlight
     overdue pending requests. Keep the existing manual office status override.
   - Bilingual wording; no DB change beyond settings.

### 4B. Public anti-fraud QR verification (minimal disclosure)
- Change `verify.php` to show only: **Valid / Expired / Revoked** (plus
  Replaced/Outdated for edited certificates), document type, issue date,
  expiry date (if set), and **masked name** (`J. Dela Cruz`). Remove full name,
  purpose, signatory, and full fingerprint from the public page. Keep generic
  not-found behavior, `no-store`, `noindex`, rate limiting, and add bilingual
  copy.
- Add settings: `verification_valid_days` (0 = no expiry) and a server-side
  HMAC key generated once in settings. New QR URLs include the existing random
  code plus an HMAC signature; `verify.php` validates the signature before DB
  lookup. Existing legacy QR codes (64-hex codes) remain accepted.
- Add `verification_expires_at`, `verification_revoked_at`,
  `verification_revoked_reason`; admin-only "Revoke QR" action with reason;
  keep edit-certificate code rotation as Replaced/Outdated. Populate the
  verification tombstone table on approval/issue.
- Update certificate/claim-stub QR generation to the new signed URL; coordinate
  with the pending QR size/logo polish plan.
- Acceptance: valid/expired/revoked/replaced/unknown cases; phone scan works;
  public page exposes only masked data; old certificates still verify; all
  revocation/print actions logged.

### 4C. Grant-ready impact & analytics dashboard
- Add `requests.source` (`online` vs `walk_in`; default `online`, set by staff
  walk-in form; backfill assisted rows from logs where possible).
- Admin-only `staff/reports.php` with month picker + KPI cards:
  total requests, processed/approved/rejected/pending, average turnaround
  (created → processed), online vs walk-in share, top document types, repeat
  requesters (same name+birthdate appears ≥2; aggregate count only), senior
  share (age ≥ 60 at request date), fee-exempt count, and fees/OR totals if 4D
  is built.
- One-click **monthly CSV** (aggregate + optionally detail with warning) and
  **printable report** (browser "Save as PDF"; no server PDF library needed)
  with barangay header, month, prepared-by line. Log exports. Suppress very
  small breakdown cells (e.g. < 5) to reduce re-identification risk.
- Acceptance: numbers match manual SQL spot checks; report prints cleanly on
  A4; no raw resident data in aggregate report.

### 4D. Fee & exemption transparency
- Settings: per-document fee table (amount/label/free flag) + configurable
  exemption reasons (e.g. First-Time Jobseeker RA 11261, Indigency, Senior
  Citizen, PWD, other) with bilingual labels; no legal rules hard-coded.
- Migration on `requests`: `fee_amount DECIMAL(10,2) NULL`,
  `fee_exempt TINYINT(1) DEFAULT 0`, `exemption_code VARCHAR(40) DEFAULT ''`,
  `or_number VARCHAR(40) DEFAULT ''`, `released_at DATETIME NULL`,
  `released_by VARCHAR(50) DEFAULT ''`.
- Staff approve/release flow: auto-fill fee from settings, exemption chips,
  optional OR number (warn on duplicate; allow one OR covering multiple
  documents), release timestamp; log fee/exemption/OR changes. Public form,
  claim stub, Track page, and daily release log show fee/exemption/OR.
- Treasurer reconciliation CSV (date range; staff/admin only, formula-safe,
  warned as personal data). No online payment gateway.
- Acceptance: fee-exempt requests show 0/waived clearly; OR reconciliation
  matches printed claim stubs/release log; no OR required for exempt docs.

### 4E. Multi-barangay / white-label configuration
- Extend the existing `barangay_settings` + `config/settings.php` pattern into
  one clean profile: add weekly office hours + holiday closures, processing
  days, fee table, retention days, verification validity, demo/watermark mode,
  and branding (seal/logo uploads with image validation, protected storage,
  deploy excludes, fallback to existing `staff/seal.png` / `staff/bagong.png`).
- Move hard-coded document catalog/purposes/minimum ages/labels into a single
  validated config source shared by `index.html`, API, staff forms, certificate,
  verification, and reports so another barangay can rename/add documents
  without editing source code.
- Admin "Export profile JSON / Import profile JSON" (no secrets, no resident
  data) + `docs/WHITE_LABEL.md` with a same-day setup checklist for a new
  barangay. Keep existing installs working with current defaults.
- Acceptance: fresh clone + DB + profile import + seal/logo/signature upload
  produces a branded portal without code edits.

### 4F. Backup & continuity
- Admin-only `staff/backup.php`: one-click database backup download (SQL or
  JSON; chunked, gzip if available, timestamped, no-store, never stored in
  `htdocs`), logged; show "last backup" age with a reminder if older than 7 days.
  Note InfinityFree free hosting may not provide cron; document manual weekly
  backup + optional external cron if available.
- Printable daily release log (`staff/release-log.php?date=YYYY-MM-DD`):
  released/approved requests, reference, resident name, document, fee/exempt/OR,
  processed/released by and time, signature lines for staff/treasurer.
- Add printable blank paper request form for outage fallback (encode later via
  walk-in form). Document restore test in `docs/BACKUP_RESTORE.md`.
- Acceptance: backup downloads and imports into a test DB; daily log prints on
  one page; no secrets/backups committed or left in web root.

## Clearance-Only Capstone Site — Phase 4 tight scope (pilot/POC)

Note: adding QR verification to capstone is a **scope change** from the earlier
"no verification on capstone" decision; confirm before implementing. Keep it
minimal and do not merge main privacy/edit/accounts features.

### 4G-1. One-tap purpose chips
- Replace the purpose `<select>` in capstone `index.html` with large 48px+
  tappable chips: Local Employment, Bank Account, School Requirement,
  Valid ID / Postal, Travel, Other (reveals required details input).
- Keep `purpose` field values aligned with capstone `api/submit-request.php`
  allowed list; validate Other requires details; bilingual if/when the
  accessibility port lands; unit tests for allowed/unknown purposes.

### 4G-2. Masked QR verification page (lightweight)
- Capstone-only migration on `requests`: `verification_code CHAR(64) NULL
  UNIQUE`, `verification_expires_at DATE NULL`, `verification_revoked_at
  DATETIME NULL`, `released_at DATETIME NULL` (or equivalent minimal columns).
- Generate code on approval; add QR block to capstone `staff/certificate.php`
  (reuse self-hosted `assets/vendor/qrcode.min.js`); add capstone `verify.php`
  showing **Valid / Released / Expired / Revoked** + clearance number + issue
  date + expiry date + masked name (`J. Dela Cruz`), bilingual, rate-limited,
  no-store/noindex, generic not-found, no address/birthdate/purpose.
- Admin/staff release action sets `released_at` (shows Released); optional
  revoke with reason. Acceptance: live phone scan demo for defense; expired/
  revoked cases; no PII beyond masked name.

### 4G-3. Bilingual status & rejection templates
- Template map (EN + FIL) for quick-select staff reasons, e.g.:
  - Incomplete address / Kulang ang address
  - Bring valid ID to hall / Magdala ng valid ID sa barangay hall
  - Name mismatch / Hindi tugma ang pangalan
  - Duplicate request / May existing na kahilingan
  - Other (custom note)
  Plus approval templates (e.g. "Ready for pickup / Puwede nang kunin").
- Add `remarks_code VARCHAR(40) DEFAULT ''` (or store canonical template key)
  and keep `remarks` free-text fallback; staff dashboard reject form shows
  chips/quick-select + optional note; capstone `track.php` renders the
  template in the selected language (or free-text fallback) with clear next
  step. Log rejection reason code. Tests for template rendering + fallback.

### 4G-4. Built-in thesis / capstone metrics (anonymous UX)
- New `ux_events` table: random `session_key` (sessionStorage, not a cookie/
  fingerprint), event name, step, elapsed_ms, field-error codes (not values),
  1–5 rating answers, server timestamp; **no IP, name, birthdate, address, or
  free-text PII**. Retention cleanup (e.g. 180 days) + privacy notice mention.
- `api/ux-event.php`: rate-limited POST, whitelisted events only, server
  timestamp; `assets/ux-metrics.js` logs form start, step views/completions,
  validation errors (field code only), submit success, and optional 3-question
  success rating (ease 1–5, found document quickly yes/no, would recommend
  1–5; no free text or clearly warned no personal info).
- Admin `staff/metrics.php`: funnel (step 1→2→3→submit), drop-off point,
  average time Step 1→Submit, validation error counts by field, rating
  distribution, CSV export, small-sample suppression. Gives real quantitative
  data for the capstone evaluation chapter.
- Acceptance: metrics survive normal validation errors; no PII stored; dashboard
  totals match raw event counts; privacy notice updated.

## Suggested implementation order & dependencies
1. **4A consent + processing targets + audit hash chain** (fast compliance wins; 4A retention/tombstone should land with 4B).
2. **4B verification minimal disclosure + signed QR + expiry/revocation + tombstone** (migration on main; coordinate with QR polish).
3. **4C analytics dashboard + source column** (migration on main; quick grant story).
4. **4D fees/exemptions/OR + daily release log** (implemented as S5 with configurable Barangay Settings policy + additive migration; deployed + Database Upgrade applied + live-verified 2026-12-24; remaining: configure actual barangay/treasurer fee amounts/exemptions).
5. **4E white-label profile/export + branding + guide** (config refactor; no data migration or settings-only).
6. **4F backup download + restore test + printable release log** (if not already covered in 4D).
7. **4G capstone pilot features** (purpose chips → rejection templates → masked verify → UX metrics). Can start after main patterns for templates/verify are validated; capstone migration required for QR columns only.

## Constraints / decisions needed before building
- Retention periods for requests, logs, verification tombstones, UX events.
- Whether certificates expire for QR verification (default days; 0 = never).
- Fee schedule and exemption list approved by the barangay/treasurer.
- Confirm capstone gets lightweight QR verification (scope change).
- Whether UX metrics should also run on main (same anonymous pattern) or capstone only.
- Branding uploads vs server-managed seal/logo files; hosting cron availability.

## Pitch framing
- **Capstone site**: focused clearance-only pilot/proof-of-concept — fast to test with residents, live QR demo, thesis metrics.
- **Main portal (`kilo-work`)**: scalable, privacy-compliant barangay service platform built from pilot findings — consent/retention, tamper-evident audit, anti-fraud verification, measurable impact, fee transparency, white-label replication, backup continuity.
