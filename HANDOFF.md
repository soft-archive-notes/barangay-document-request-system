# Handoff
Project: Barangay Document Request System
## Read first
- Work log is `~/LOG.md` (outside the repo); no `.log` files exist in this repo.
- Only shell file is `tests/run.sh`. No `password_rotation.sh` or any `*rotation*` file exists in the repo.
## Current task
- **Allow minors (15–17) to apply with parent/guardian consent (2026-12-26) — DEPLOYED live, DB migrated, live-verified**; see "2026-12-26 — Minor applicants (15–17) with guardian consent" below. Picked up and completed Kilo's WIP per user's clarified rules: min online age 15; Indigency/Residency/Good Moral/Jobseeker 15+; Clearance 15–17 only for first-time jobseeking (`Employment`), otherwise 18+; Business/Cedula 18+. Guardian name/relationship/contact/consent timestamp required for eligible minors; exact bilingual consent wording; certs print actual age with no guardian line; staff verify consent in person (checkbox limitation noted). Local checks pass (203 unit checks, PHP lint, inline JS, diff check); committed/pushed `72636ef` on `kilo-work`; proot clone synced preserving local-only files. Live: backed up DB (`~/backups/minors-live-20261226/db/predeploy.sql.gz`) + all 10 replaced files outside repo (mode 600); Database Upgrade applied 4 guardian columns (0 missing/0 blocked); 10 files uploaded with temp+size+SHA-256 verify and atomic replace, all remote hashes match local, no temp leftovers; live checks passed including public API validation/persistence, staff dashboard/approve/claim stub/new-request, certificate actual age/no guardian line, audit chain intact (117 hashed + 78 legacy, head 220), temp test rows deleted (back to 20 requests), temp endpoints deleted/404, admin logged out. Still pending: 2026-12-26 office status update to Closed / `Closed – Weekend.`; delete live `.kilo/kilo.jsonc` only after explicit user OK.
- **Phase 4 S5 fees, exemptions, OR & release flow (2026-12-24) — DONE, DEPLOYED to main `/htdocs`, live-verified**; see "2026-12-24 — S5 fees, exemptions, OR & release flow (DONE + DEPLOYED)" below. Live pre-change DB + file backups saved outside repo at `~/backups/s5-live-20261224/`; Database Upgrade applied all 7 additive changes (34/34 applied, 0 missing); temporary live requests verified approval fee/OR, release, waiver, duplicate-OR warning, claim stub/Track/release log, reports + formula-safe treasurer CSV, and audit chain intact; temp requests/endpoints/session removed. Policy confirmed 2026-12-24: all barangay documents are free (no fees). Live settings now mark every document Free at PHP 0.00; legacy approved rows backfilled to free PHP 0.00; repo defaults updated to all-free; fee table remains editable if policy changes later. No SMS/online payments; capstone port untouched.
- **Phase 4 S6 + certificate QR/logo print fixes (2026-12-23) — DONE, DEPLOYED to main `/htdocs`, live-verified (34/34 checks + screenshot follow-up)**; see "S6 white-label, backup, daily release log + certificate QR/logo fixes" below. Added admin Profile & Branding (JSON export/import without secrets + PNG seal/logo uploads), admin Backup & Continuity (streaming SQL/SQL.gz, 7-day reminder), printable Daily Release Log for signed-in staff, docs `WHITE_LABEL.md` / `BACKUP_RESTORE.md`, larger 600px/L QR with quiet zone and visible verify host, cache-busted certificate logos, and styled certificate preview in edit-certificate. Screenshot follow-up fixed Indigency certificate footer/QR clipping at the bottom of the fixed sheet (compact spacing + JS auto-fit `.sheet`); live checked on approved Indigency id 21. No DB migration needed. Pending: user visual print re-check / physical phone QR scan, replace placeholder logos via Profile & Branding, capstone port, usability test. (S5 fee/OR schema is now live.)
- Phase 2 live verification + certificate fixes (2026-12-23) — DONE and DEPLOYED to main `/htdocs`; see "Phase 2 live verification + certificate fixes" below. Fixed blank certificate QR, duplicate address city, "Logo" caption, +390s DB timestamp skew, and edit-certificate save/transaction failure; live logos replaced with valid PNGs; live walk-in/QR/expiry/edit/revoke/CSV flows verified; temp requests/endpoints removed; user request 21 intact. Pending: A4 print visual check, physical phone scan, S5 fees/OR, capstone port.
- Latest slice (2026-12-23, merged to `kilo-work` at `1a0af34`, pushed and DEPLOYED to main `/htdocs`): Phase 4 Group B (S2 + S3) + S4 monthly analytics/treasurer CSV. Slice 1 (`5205d77`) is also live and verified. Main site files verified live 2026-12-23 (all changed remote files match local sizes; home/privacy/portal-info/login/verify load; staff pages redirect to login when unauthenticated).
- **Deploy caveat (2026-12-23)**: the lftp mirror deploy of `1a0af34` stalled on InfinityFree and left remote `staff/dashboard.php` at 0 bytes (blank page). Killed the stalled lftp after it had uploaded most files, then uploaded `staff/dashboard.php` + remaining changed files (`schema.sql`, `staff/db-upgrade.php`, `staff/logs.php`, `staff/new-request.php`, `staff/reports.php`, `staff/retention.php`, `staff/settings.php`) via curl FTP using temp file + size verification + rename retries because InfinityFree FTP intermittently reported 226 but stored 0 bytes. All changed remote files now match local sizes and temp files were removed. If using `deploy.sh` again, expect this host flakiness and verify remote file sizes.
- Group B database migration — **APPLIED on live DB 2026-12-23** (screenshots verified): Database Upgrade reported "7 change(s) applied", 0 missing / 0 blocked / 27 applied. Monthly Report no longer shows the source-upgrade notice (Online 19, Walk-in 0, Unknown 0 for Dec 2026) and Data Retention preview shows "Audit chain intact — 1 hashed row(s), 78 legacy unhashed row(s)". User has backed up DB.
- Monthly Report mobile overflow fix (`def292d`, deployed 2026-12-23): suppressed "Fewer than 5 (suppressed)" numeric cells no longer forced `white-space: nowrap`, table cells wrap with `overflow-wrap: anywhere`, tighter padding/font on ≤600px screens. User confirmed fixed on phone after refresh (2026-12-23).
- Low digital literacy accessibility (Phase 1 + Phase 2, no SMS) — IMPLEMENTED and DEPLOYED on main `kilo-work` (`a4968f2`); deploy completed 2026-12-22. Capstone port + Phase 3 usability test still pending.
- Live DB migration — APPLIED on live InfinityFree DB via `staff/db-upgrade.php` (typed `UPGRADE`, DB exported first for backup): `certificate_edits` table + all additive columns/indexes applied. Certificate QR verification and certificate editing are now usable.
- Proot clone note (2026-12-23): the Ubuntu proot clone had separate local commits (531b0b7, 4884163, 534003e) that marked the migration applied and made a simpler hardcoded 1A+1B attempt. Their factual migration-applied updates were folded in here; the simpler 1A+1B code is superseded by `86c1ada` (server-side versioned notice, configurable targets) so the proot clone is reset to `origin/kilo-work`.
- Work split / execution plan for `kilo-work` — see workspace-root `WORK_BREAKDOWN.md` ("Execution plan for `kilo-work`", 2026-12-23): streams S1–S6, action checklist, course, and shared-file rules. Main work stays with the primary agent; no heavy decisions delegated.
- Phase 4 Government Readiness & Grant Features — PLANNED in workspace-root `PHASE4_GOVERNMENT_READINESS_PLAN.md` (proposed; awaiting approval; no code/migration yet); `docs/LOW_DIGITAL_LITERACY_PLAN.md` links to it.
- Check website error + review recent updates — DONE (fixes committed + pushed to `kilo-work` as `94db30a`; not deployed).
- QR verification / certificate polish (logos, QR size + URL, endpoint tests, placeholder officials) — PLANNED below, awaiting go-ahead.
- Compare barangay clearance with the main features and list what's missing — DONE.
- Solidify the plan before changing code — DONE.
- Rotate MySQL password + FTP-deploy config/database.php — DONE (see Rotation log below).
- Implement Editable Certificate feature — DONE (see Changes below).
## S6 white-label, backup, daily release log + certificate QR/logo fixes (2026-12-23)

Implemented on `kilo-work`, committed + pushed to `origin/kilo-work`, and DEPLOYED to main `/htdocs` (no database migration). Live pre-change copies backed up to `~/backups/s6-live-20261223/`; live test backup saved to `~/backups/s6-live-20261223/barangay-live-s6-test-20261223-194815.sql.gz` (mode 600; outside repo).

- **Certificate QR/logo fixes (screenshot feedback)**: `staff/certificate.php` QR now renders 600×600 with `CorrectLevel.L` in a `1.55in` white box with `.10in` quiet-zone padding, loads `qrcode.min.js?v=3`, and prints the official verification host (`verify-site`) plus the full URL; `config/certificate_render.php` outputs the host and cache-busts logo URLs (`seal.png?v=<mtime>-<hash>`, `bagong.png?v=...`) so browsers drop previously cached broken images. `staff/edit-certificate.php` preview now wraps the certificate in `.cert-sheet` styles, shows preview on initial GET, and initializes the QR at 600px/`CorrectLevel.L`.
- **S6 Profile & Branding (`staff/profile.php`, admin-only)**: exports public barangay settings as `barangay-portal-profile` JSON v1 and imports with the same validation as Barangay Settings; excludes/ignores `verification_hmac_key`, `audit_chain_anchor`, `captain_signature_file`, `last_backup_at`, staff, requests, logs, and resident data. Uploads validated PNG replacements for `staff/seal.png` / `staff/bagong.png` (≤1 MB, 10–3000 px, finfo + getimagesize, atomic replace).
- **S6 Backup & Continuity (`staff/backup.php`, admin-only)**: streams a timestamped SQL dump (`.sql.gz` via `deflate_init` when available, else `.sql`) directly to the browser with `Cache-Control: no-store`; never writes under `htdocs`. Dumps all base tables with `SHOW CREATE TABLE` + batched INSERTs; logs the download; updates `last_backup_at` and shows a reminder when no backup is recorded or older than 7 days. New helpers in `config/backup.php`; `last_backup_at` added to settings defaults.
- **S6 Daily Release Log (`staff/release-log.php`, any signed-in staff)**: printable A4 log for approved/released requests for one Asia/Manila day (prev/next/today/date picker, invalid date falls back to today). Shows reference, resident name, document, time, processed/released by; fee/exemption/OR columns render conditionally once S5 schema columns exist; includes staff/treasurer signature lines and logs each view. Helper dates in `config/release_log.php`; linked from admin nav, dashboard toolbar, reports, settings, profile, and backup pages.
- **Docs/tests**: new `docs/WHITE_LABEL.md` and `docs/BACKUP_RESTORE.md`; updated `README.md`, `docs/OPERATIONS.md`, `docs/TEST_PLAN.md` (QR test #95 updated to 600px/`CorrectLevel.L`/`1.55in` + one-sheet footer fit; S6 checks #101–112); `tests/unit.php` adds profile export/import/secret-exclusion, backup SQL escaping/reminder, release-log date, QR markup, print-fit, and logo cache-bust checks (145 checks total).
- **Print-fit follow-up (screenshot review)**: user screenshots confirmed logos, larger QR, verify host, and Daily Release Log link render correctly, but the longer Indigency certificate clipped the QR/footer at the bottom of the fixed 8.5×13in `.page` (`overflow:hidden`). Fixed `staff/certificate.php` by tightening section paragraph/signature/verify spacing and adding a `.sheet` wrapper with JS `fitCertificate()` (runs on load/beforeprint, scales content down slightly if it still exceeds the sheet height, max 0.72); matching compact spacing added to `staff/edit-certificate.php` preview. Deployed those 2 files to live `/htdocs` (sizes 13682 / 17362 bytes verified, no temp leftovers); authenticated live check on approved Indigency id 21 confirmed 200, `.sheet` wrapper, `fitCertificate`/`beforeprint` script, QR markup/verify host, and compact preview CSS with no PHP errors.
- **Live verification (2026-12-23)**: all 15 changed/new PHP files uploaded with size verification; all remote sizes match local, no temp/leftover files; public/unauthenticated staff pages redirect to login; temporary token-protected admin session tested profile GET/export/bad import/invalid PNG upload/bad CSRF (403), backup GET + gzip download (42,255-byte SQL decompressed; 8 tables incl. requests/staff/logs/settings/tombstones), backup reminder updated to Today, release log today + 2026-12-18 rows + invalid date fallback, dashboard/admin/settings links, approved certificate id 21 QR/logo cache-bust markup and signed verify URL, edit-certificate preview styles/QR init, live seal/logo PNGs + cache-busted URL (22,813 / 10,574 bytes). Temp session destroyed and temp endpoints deleted; audit chain intact afterward (`audit_chain_verify`: ok, 64 hashed + 78 legacy, broken_id null, head id 167). Log entries created by the live checks are normal activity (profile export, backup download, release-log views, opened certificate). Remaining manual checks: user visual A4 print / physical phone scan.

## 2026-12-24 — S5 fees, exemptions, OR & release flow (DONE + DEPLOYED)

Implemented on `kilo-work` (`4454e7a`, docs `ff16a7f`; pushed to `origin/kilo-work`), then deployed to main `/htdocs` and live-verified.

- **Pre-deploy backups**: live DB backup `~/backups/s5-live-20261224/db/s5-predeploy.sql.gz` (48,107 bytes decompressed; 8 tables, pre-S5 `requests` schema verified; mode 600) and live copies of all replaced files under `~/backups/s5-live-20261224/files/`.
- **Deployment**: uploaded 12 changed/new files (`config/fees.php` first as new dependency, then `config/settings.php`, `api/portal-info.php`, `index.html`, `track.php`, `staff/settings.php`, `staff/dashboard.php`, `staff/claim-stub.php`, `staff/release-log.php`, `staff/reports.php`, `staff/db-upgrade.php`, `schema.sql`) using targeted ftplib temp-upload + size-verify + atomic replace with retries for InfinityFree's intermittent 0-byte stores; final verify showed all remote sizes match local, no `.s5new`/`.s5old` leftovers, no full mirror deploy.
- **Additive migration applied**: ran `staff/db-upgrade.php` with `UPGRADE` after backup; 0 missing / 0 blocked / 34 already applied. Verified live `requests` has `fee_amount`, `fee_exempt`, `exemption_code`, `or_number`, `released_at`, `released_by` and `idx_requests_or_number`.
- **Live verification**:
  - Public `api/portal-info.php` returns `fees` (7 documents) + `exemptions` (5 defaults); public homepage renders fees/exemptions; no payment UI/controls.
  - Barangay Settings: invalid negative fee rejected without saving; custom fee label/amount `123.45` + added `TESTEX` exemption saved and reflected publicly, then restored to original/default values (0.00 + sample exemptions).
  - Temporary online test requests (ids 24/25, later deleted): approval stored fee `123.45` + OR `S5-OR-LIVE-20261224`, dashboard/Track/claim stub/release log displayed it; marking released stored `released_at` + `released_by=dataadmin` across dashboard/Track/stub/log.
  - Second test request approved with the same OR showed duplicate-OR warning naming the other ref but saved; released-now at approval stored release fields; editing to waived (`fee_exempt=1`, code `RA11261`, amount `0.00`, blank OR) kept release fields, removed the duplicate warning, and displayed `Waived (PHP 0.00) — RA11261` on dashboard/Track/stub/release log.
  - Reports page rendered fee summary; detail CSV included new fee/exemption/OR/release columns and formula-safe test name `'=S5LIVE2`; treasurer CSV had stable headers/values and formula-safe name; reversed date range returned 400.
  - Cleanup: temporary admin session logged out; temp endpoints (`s5admin.php`, `s5backup.php`, `s5check.php`) deleted and verified absent; test requests deleted (back to 20 requests); audit chain verify afterward: ok, 95 hashed + 78 legacy, broken_id null, head id 198; logs 173 (normal live-check activity retained).
- **Free-document policy update (2026-12-24, after deploy)**: user confirmed every barangay document is free. Updated `config/settings.php` default `fee_free_*` to `1` for all 7 document types, updated `staff/settings.php` hint, made `index.html` show "Document fees: all free" + no-payment note and hide exemption list when every fee is free (success stub says "no fee required"). Deployed updated `config/settings.php`, `staff/settings.php`, and `index.html` with temp+size-verify (remote sizes 16,606 / 21,854 / 93,837 match local; no leftovers). Set all live `fee_free_*` settings to Free with PHP 0.00, backfilled 19 legacy approved requests from NULL fee to `0.00` (logged once via audit chain; dashboard now shows `Free (PHP 0.00)`), and verified public API returns `free: true` for all 7 fees + live homepage contains the all-free summary/note/stub text; audit chain intact. Fee table stays editable if barangay policy changes later.

## Phase 4 Group B — S2 audit chain + S3 verification/retention core (2026-12-23)

Implemented on worktree branch `kilo-work-groupb` (based on `5205d77`); single additive migration bundle in `schema.sql`, `docs/MIGRATION.md`, and `staff/db-upgrade.php`. Not deployed; live DB has NOT been upgraded for these columns/tables yet.

- **Audit hash chain (S2)**: new `config/audit.php` (`audit_entry_hash`, `audit_chain_head`, `audit_chain_verify`); `staff/auth.php` `log_action()` appends `prev_hash` + SHA-256 `entry_hash` inside a lock/transaction (joins outer transactions); `logs` gets `prev_hash`/`entry_hash`; legacy rows are reported as an unhashed prefix; `staff/logs.php` shows chain status + head hash and includes hashes in CSV export; retention purge keeps a chain anchor setting.
- **Request source**: `requests.source` (`online` default; staff walk-in form stores `walk_in`); `request_create()` takes optional `$source` and tolerates pre-migration schema.
- **Retention + tombstones (S3)**: new admin `staff/retention.php` (preview counts, type `PURGE`, CSRF) purges old requests + their `certificate_edits`, writes minimal `verification_tombstones` for verified rows first, purges old logs as an id prefix preserving `audit_chain_anchor`, cleans old tombstones/rate limits; refuses to purge verified requests if tombstone table is not migrated. Settings: `request_retention_days`, `log_retention_days`, `verification_retention_days` (0 = keep forever). Settings page + admin nav links added.
- **Minimal QR verification (S3)**: `verify.php` now shows Valid / Expired / Revoked / Replaced, document type, masked holder name (`J. Dela Cruz`), issue date, expiry date, short fingerprint only; hides full name, reference, purpose, address, birthdate, signatory, contact details. Verified requests are revocable by admin from `staff/dashboard.php` (reason required; shows revoked note); revocation/expiry set on `requests`. Server-side HMAC signing key `verification_hmac_key` auto-generated and preserved on settings save (legacy unsigned QR links still verify; supplied signatures must match); signed QR URL used in `config/certificate_render.php` + `staff/certificate.php`. `verification_valid_days` (0 = never) sets expiry when a code is issued/re-issued. Replaced codes from edits show Replaced via edit history or tombstone. Retention tombstones keep old QRs meaningful after request purge.
- **Fixes in this slice**: `save_settings()` joins an existing transaction instead of nesting; `verification_ensure_for_request()` duplicate-code retry updates bound params, preserves revoked tombstones, and handles zero dates; `verify.php` falls back to tombstone status; edit-certificate preview after save reloads fresh settings on redirect.
- **Migration additions**: `requests.source`, `requests.verification_expires_at`, `requests.verification_revoked_at`, `requests.verification_revoked_reason`, `logs.prev_hash`, `logs.entry_hash`, table `verification_tombstones`; new settings defaults (`verification_valid_days`, `verification_hmac_key`, retention days, `audit_chain_anchor`).
- **Tests**: `tests/unit.php` adds checks for Group B settings bounds, QR signing key ignored from POST, HMAC sign/verify, signed URL, masked name, expiry date, status precedence (valid/expired/revoked/replaced), audit entry hash determinism/prev/content sensitivity. `php -l` clean on all PHP files; `git diff --check` clean.
- **Deliberately deferred**: fees/exemption/OR fields and release log (S5) still need fee schedule + exemption decisions; analytics (S4) and capstone port not started; proot clone not yet synced to Group B.

## Phase 4 S4 — monthly analytics + treasurer CSV (2026-12-23)

Implemented on worktree branch `kilo-work-reports` (stacked on Group B commit `47aa8f5`); no new schema/migration. Not deployed; live DB does not need another upgrade for this slice beyond Group B.

- New `config/reports.php` pure helpers: month validation/bounds/shift (Asia/Manila), age on date, turnaround hours/format, small-cell suppression threshold 5, percentage/text, source labels, treasurer date-range validation (max 366 days); all covered in `tests/unit.php`.
- New admin-only `staff/reports.php` (linked from `staff/admin.php` as Monthly Report):
  - Month picker (prev/next/current), printable A4 report (browser Print / Save as PDF; hides toolbar) with barangay header, month, prepared-by line, generated timestamp.
  - KPI cards: total, approved, rejected, pending, average turnaround (created → processed); request source split (online/walk-in/unknown, pre-migration falls back to all online with notice); top document types; senior citizens age 60+ at request date; repeat requesters (same name+birthdate, 2+ requests in month, aggregate count only).
  - Small breakdown cells (1–4) show "Fewer than 5 (suppressed)" and suppressed shares; aggregate-only page/print (no raw resident names/birthdates).
  - Optional fees/OR summary renders when `fee_amount`/`fee_exempt` columns exist (future S5), else explanatory note.
  - Exports (admin-only, CSRF-free GET like logs export, formula-safe via `config/export.php`, logged in activity log, 5,000-row cap): monthly summary CSV (aggregate), monthly detail CSV (raw resident data with confirm warning), treasurer reconciliation CSV for a validated date range with stable fee/exempt/OR headers (blanks until S5 columns exist).
- Docs updated: `README.md`, `docs/TEST_PLAN.md` (checks 88–94), `docs/OPERATIONS.md`, `WORK_BREAKDOWN.md`.
- Checks: `php -l` clean on changed/new PHP, `php tests/unit.php` all pass, `git diff --check` clean.
- Next: merge Group B then reports to `kilo-work`, deploy after `5205d77` deploy finishes and host is stable, run Database Upgrade, verify live.

## Error check / update review (2026-12-22)
Found and fixed:
1. Privacy consent update (`cc1fa24`) inserted `consent_given_at` and `privacy_notice_version` but never added them to `schema.sql` or `docs/MIGRATION.md`. On any DB without those columns, `api/submit-request.php` fails with a 500 ("Unable to submit request. Please try again.") — the likely live website error.
   - Added both columns to `schema.sql` and the migration SQL + verify notes in `docs/MIGRATION.md`.
   - Made `api/submit-request.php` tolerate the old schema (falls back to the original INSERT column list until migration is applied) using `db_has_column()`.
2. Certificate editing update (`424f59e`) did not actually re-issue the verification code on edit: `verification_ensure_for_request()` kept the old code, so old QR codes stayed "verified" and the "Replaced / Outdated" path never triggered.
   - Added `$forceNewCode` parameter; `staff/edit-certificate.php` passes true for approved requests, which rotates the code and records the old one in `certificate_edits`.
3. `config/schema.php` allowed-table list omitted `certificate_edits`, so `verify.php`'s replaced-code lookup always returned empty. Added it.
Tests: `php -l` clean on changed PHP files; `php tests/unit.php` all 46 checks passed.
Still needed on live: apply the new `ALTER TABLE requests ADD COLUMN consent_given_at ..., privacy_notice_version ...` migration (backup first). Not deployed. Note: live phpMyAdmin reported `#1060 Duplicate column name 'consent_given_at'`, so that column already exists there; `privacy_notice_version` still needs to be checked/added (migration SQL is now split into two single-column statements).
## Dashboard header layout fix (2026-12-22)
- `staff/dashboard.php`: replaced the inline-flex action wrapper in the "Signed in as" card with a `.session-actions` column. "My Account" and "Log out" now stack, stretch to equal width, and align to the right edge of the card; username + role badge stay left. Added a `max-width: 360px` adjustment so it fits small phones. Layout-only change; logout form/token behavior unchanged.
- Upload: `staff/dashboard.php` only (no DB changes).
- `deploy.sh`: added excludes for `HANDOFF.md` and `google*.html` so FTP deploys do not upload internal handoff notes or delete Google Search Console site-verification files.
- Ported the same layout fix to the clearance worktree (`~/barangay-capstone-clearance`, branch `capstone-clearance`) and pushed it to `origin/capstone-clearance`. Deployed to both live sites on 2026-12-22: main `/htdocs` (also uploaded `api/submit-request.php`, `config/schema.php`, `config/verification.php`, `staff/edit-certificate.php`, `.kilo/kilo.jsonc`; preserved `google*.html`), capstone `/barangay-clearance.infinityfree.me/htdocs` (uploaded `staff/dashboard.php`, removed `install_images.php`). Clearance branch remains intentionally clearance-only (no privacy/edit/verify implementation).
- Chrome still shows "Dangerous site" red interstitial while another browser opens the site: this is Google Safe Browsing (client-side flag), not a server/code error. Check Search Console Security & Manual Actions review status; wait for Google review/cache refresh; consider custom domain if shared `infinityfreeapp.com` parent domain is flagged.

## Plan — QR verification / certificate polish (2026-12-22)

Stack: PHP 8 + MySQL/PDO, vanilla JS, Apache `.htaccess`, vendored `qrcode.min.js`
and `html5-qrcode.min.js`. No framework/build step.

Findings from current code:
- `config/certificate_render.php::certificate_logo()` emits relative `<img src="seal.png">`
  / `<img src="bagong.png">`. Files exist locally (`staff/seal.png` 600x600,
  `staff/bagong.png` 600x300) and are tracked, but `deploy.sh` intentionally
  excludes `seal.png`/`bagong.png`, so the live server must have them separately.
  Relative URLs can also break in saved/printed copies. CSP already allows
  `img-src 'self' data:`, so Base64 data URIs are safe.
- Certificate QR: `.verify-qr` is `0.95in` (~91px) with only `3px` padding and a
  black border; JS renders a `104px` canvas. `qrcode.min.js` defaults to high
  error correction (`H`) and has no built-in quiet zone, so the code is denser
  and has too little white margin.
- Verification URL: `verification_public_url()` returns
  `<base>/verify.php?code=<64 hex>` (~105 chars). That makes the QR dense.
- `verify.php` already verifies approved rows and shows title, reference,
  holder, purpose, approval date, signatory, short + full fingerprint. Missing /
  malformed / unknown / tampered codes get the generic "No matching approved
  certificate found." page (privacy-preserving); replaced codes show
  "Certificate Corrected"; rate limit is 60 req / 10 min per IP.
- Placeholders: defaults in `config/settings.php` still have
  `HON. JUAN DELA CRUZ`, `SAMPLE MEMBER 1..7`, `HON. SAMPLE SK CHAIRMAN`,
  `SAMPLE SECRETARY`, `SAMPLE TREASURER`; fallbacks in
  `config/certificate_render.php` and `config/verification.php` say
  `HON. SAMPLE PUNONG BARANGAY`. `watermark_enabled` defaults to `1`
  (`SAMPLE - NOT VALID`). Live DB `barangay_settings` values override defaults
  once saved in Admin → Barangay Settings.

### 1. Fix header assets
- Change `certificate_logo()` to read the server-side file and return an inline
  `data:<mime>;base64,...` URI (validate PNG/JPEG/WebP, cap size), with the
  current dashed-circle placeholder fallback if the file is missing/unreadable.
  This keeps logos in print/PDF saves and avoids relative-path breakage.
- Verify `staff/seal.png` and `staff/bagong.png` exist on the live server
  (deploy excludes them); upload manually via File Manager/FTP if missing.
- Add a unit check for the data-URI helper.

### 2. Improve QR readability + URL structure
- QR CSS/JS: display ~1.25in–1.35in (~120px on screen) with a proper white
  quiet zone (>= 4 modules, e.g. `padding: 8–10px`, white background, subtle
  outer border); render canvas at higher resolution (e.g. 240–300px) so print
  stays sharp; set `correctLevel: QRCode.CorrectLevel.M`, pure `#000`/`#fff`.
- Short URL: add `.htaccess` rewrite `^v/([a-f0-9]{32,64})/?$ -> verify.php?code=$1`
  and have `verification_public_url()` return `<base>/v/<code>`.
- Option (recommended for density): issue new codes as 32 hex chars (128-bit)
  via `bin2hex(random_bytes(16))`; accept both 32- and 64-hex in
  `verification_code_is_valid()` so old codes/QRs still verify. Update
  `tests/unit.php`, `docs/TEST_PLAN.md`, `README.md`, `docs/OPERATIONS.md`,
  `docs/MIGRATION.md` and schema comments accordingly. With `/v/` + 32 hex +
  ECC M the QR drops to roughly version 4–5 (~33–37 modules) vs ~61 now.
  Alternative: keep 64 hex (256-bit) and only shorten the route; QR stays dense.
- Update unit check for canonical URL and code format.

### 3. Test verification endpoint
- Unit tests: URL format, 32/64 code validation, uppercase normalization still
  works, tampered/invalid/missing codes rejected, fingerprint mismatch changes.
- Manual/staging tests with a real approved request: scan printed/saved QR;
  confirm `verify.php` shows the same Reference No., short fingerprint, resident
  name, issuance/approval date and signatory as the certificate; change one
  character in the code and confirm generic "No matching approved certificate
  found." (equivalent to "Invalid or Unverified Record"); confirm no address /
  birthdate / contact data; confirm replaced code after certificate edit shows
  "Certificate Corrected"; check rate-limit 429.
- Optional: adjust not-found heading copy to "Invalid or Unverified Record" if
  the user prefers that exact wording (keep generic body for privacy).

### 4. Replace placeholder data before live use
- Obtain the current Barangay Estefania officials list from the user/barangay;
  enter via Admin → Barangay Settings (Punong Barangay, SK Chair, Secretary,
  Treasurer, council members one per line without "HON."; certificate prepends
  "HON." to members). Save and confirm new certificates + verify page show real
  names.
- Optionally update `config/settings.php` defaults (and replace the
  `HON. SAMPLE PUNONG BARANGAY` fallback with a neutral fallback) only after
  real names are confirmed — do not guess official names.
- Keep `SAMPLE - NOT VALID` watermark enabled until the barangay authorizes live
  issuance; then disable in Settings with the confirmation checkbox.
- Note: already-approved certificates keep their snapshotted captain name;
  updating an old certificate requires the Edit Certificate flow (rotates QR).

## Findings
- Barangay Clearance (`clearance`) has full feature parity with all other document types: request form (purposes Employment/Government transaction/ID application/Travel/Other, min age 18), dashboard approve/reject with remarks + Print certificate link, `BARANGAY CLEARANCE` certificate title/body, public track.php lookup, and verify.php QR verification.
- No clearance-specific gaps. System-wide gaps (docs/OPERATIONS.md known limitations): no email/SMS, no public file uploads, no online payments, no PDF certificate snapshots, QR verification is not PKI/e-signature, no MySQL integration tests, no per-device session list, no claim-stub reprint.
- Password rotation: no `password_rotation.sh` exists in the repo. Password handling lives in config/accounts.php (policy), staff/auth.php (verify/rehash), staff/login.php, staff/account.php (self change), staff/admin.php (admin reset + session_version bump). docs/OPERATIONS.md describes manual FTP/DB password rotation only.
## Baseline (kilo-work, clean tree)
- `php tests/unit.php`: all 46 checks passed.
- `php -l` on all 29 PHP files: no syntax errors.
- `tests/run.sh` process-substitution form fails in this shell; run `php -l ...` and `php tests/unit.php` directly instead.
## Rotation log (completed)
- Script: pre-existing interactive `~/rotate_mysql_password.sh` in termux home.
- Step 1: new MySQL password saved to ~/.infinityfree_mysql_pass (mode 600).
- Step 1b: FTP password saved to ~/.infinityfree_ftp_pass (mode 600).
- Step 2: local config/database.php updated for both repos (barangay-document-request-system + barangay-capstone-clearance).
- Step 3: FTP-uploaded config/database.php to both servers (/htdocs/config/database.php, /barangay-clearance.infinityfree.me/htdocs/config/database.php).
- Step 4: server files verified byte-for-byte matching local. RESULT: both server configs updated and verified.
- No git commit performed (config/database.php is gitignored per README security rules).
## Changes — Editable Certificate (certificate edit feature)
New files:
- `staff/edit-certificate.php` — edit customer details (first/middle/last name, sex, birthdate, address, purpose, details) for a single request, with live certificate preview, Save/Cancel. CSRF-protected, prepared statements, validation, escaping. Edit works for pending and approved requests. Approved edits require a reason. Save + history + new fingerprint in one transaction. Edits logged to Activity Log.
- `config/certificate_render.php` — shared `render_certificate_body()` used by both certificate.php (print) and edit-certificate.php (preview). Certificate template/settings unchanged.

Modified files:
- `staff/dashboard.php` — Edit button added on pending cards (next to Approve/Reject) and on approved cards (next to Print certificate). Reject now requires a non-empty reason (server-side validated).
- `staff/certificate.php` — refactored to use `render_certificate_body()`; re-issues verification fingerprint after an edit.
- `config/verification.php` — `verification_ensure_for_request()` now detects stale fingerprints (hash mismatch after detail edits) and re-issues verification code/fingerprint.
- `verify.php` — old (replaced) verification codes now resolve via `certificate_edits.old_verification_code` and show "Replaced / Outdated" instead of generic not-found.
- `schema.sql` — added `certificate_edits` table (request_id, edited_by, edited_at, reason, old_values, new_values, old_verification_code, new_verification_code).
- `docs/MIGRATION.md` — added `certificate_edits` table migration + verify step.
- `HANDOFF.md` — updated.

Rules followed:
- Work only on kilo-work branch.
- No passwords, keys or resident data in files.
- Migration applied via `staff/db-upgrade.php` (UPGRADE confirmation) on live InfinityFree DB; DB exported first for backup.
- Did not change existing secrets; old unedited certificates are unaffected.
## Plan
1. Stay on `kilo-work` (already there).
2. Apply the `certificate_edits` migration (docs/MIGRATION.md) — DONE: `staff/db-upgrade.php` run with `UPGRADE` confirmation on live InfinityFree DB; DB exported first for backup. `certificate_edits` table + all additive columns/indexes applied.
3. Re-run baseline checks after any further change.
4. Update this file before stopping.
## Deployment status (main site)
- Low-digital-literacy release (`a4968f2`) — deployed 2026-12-22, deploy verified complete.
- Admin database upgrade page (`39ec011`) — deploying 2026-12-22.
- Editable Certificate + privacy consent — code deployed, migration applied, **now usable**.
- Google Search Console review — pending (client-side "Dangerous site" flag, not a server error).
- Clearance capstone (`capstone-clearance`) — separate live site, deployed; accessibility port pending.

## Rules
- Work only on the kilo-work branch
- No passwords, keys or resident data in files
- Update this file before stopping

## Plan — Low Digital Literacy Accessibility (proposed 2026-12-22, not yet implemented)

- Answer sheet + full plan: `docs/LOW_DIGITAL_LITERACY_PLAN.md` (fill in Q1–Q6).

### Goal
Make the resident portal usable by people with low digital literacy (first-time
smartphone users, seniors, low reading confidence) without changing the core
request/tracking/verification workflow.

### Guiding principles
- One thing at a time: break the long form into short, clearly numbered steps.
- Plain bilingual wording (English + Filipino; ask whether Hiligaynon is needed
  for Barangay Estefania) with examples instead of jargon.
- Tap, don't type: big tappable choices, fewer free-text fields, larger text.
- Never lose the reference number: copy / print / QR / "remember on this device".
- Human help always visible: office hours, location, contact, "ask staff to help".
- Works on cheap phones and slow data: no heavy assets, high contrast, 48px targets.

### Phase 1 — Quick wins (no DB changes, main portal first)
1. **Plain bilingual copy**: add Filipino labels/hints beside English (e.g.
   "First Name / Unang Pangalan", "Birthdate / Kaarawan", "Address / Tirahan").
   Explain confusing document names with one-line descriptions (Cedula, Good
   Moral, First-Time Jobseeker, Business Clearance).
2. **"Which document do I need?" helper**: short plain-language guide or 3-4
   simple questions above the form mapping to the right document type, plus
   "Not sure? Ask barangay staff."
3. **Step-by-step form (3 steps)**: 1) What do you need? 2) Your details
   3) Review & submit. Progress label ("Step 1 of 3"), Back/Next, keep values
   when moving between steps, validate per step.
4. **Larger controls**: replace document-type and sex dropdowns with big visible
   radio tiles/cards; keep 16px+ inputs (avoid iOS zoom), 48px tap targets,
   clear focus states, `aria-describedby` for hints/errors.
5. **Friendlier errors**: inline message under the exact field + red summary at
   top; focus/scroll to first invalid field; plain wording; green check for
   completed required fields. Show computed age ("Age 24 — eligible") beside
   birthdate hint.
6. **Reference number safety**:
   - Success screen: large reference number, "Copy" button, "Print / Save claim
     stub" (print CSS), QR, and plain next steps ("Wait for review → check
     status → bring ID when claiming").
   - Track page: example format `IND-YYYYMMDD-XXXXXX`, auto-uppercase and strip
     spaces/punctuation, "Where do I find this?" help, link/QR that prefills
     `ref` (`track.php?ref=...`, last name still required).
   - Optional "Remember on this device" (localStorage of reference + last name
     only, with a clear note and "Forget" button) to prefill Track.
7. **Help card**: office hours/location/contact and "Ask a family member or
   barangay staff to help you" near the form and on Track; "What to bring when
   claiming" list.
8. **Accessibility pass**: 320px phone width, Android Chrome, keyboard, screen
   reader labels, contrast, 200% zoom, slow connection.

### Phase 2 — Assisted channels (small features, staff side)
- Staff "New request (walk-in/assisted)" encoding form reusing the same
  validation, with immediate printable claim stub.
- "Reprint claim stub" from the staff dashboard (also useful when residents
  lose their reference).
- Printable one-page "Paano mag-request" flyer with big steps + portal QR code
  for the barangay hall / purok bulletin boards.
- Optional SMS notification only if a real gateway is available; InfinityFree
  has no built-in SMS/email — treat as future/out of scope unless provided.

### Phase 3 — Test with real users
- Usability test with ~5 residents (include seniors / first-time smartphone
  users): task = request a document and track it with no help. Measure
  completion, time, and where they get stuck.
- Short Filipino feedback form; fix top 3 friction points.
- Re-run `php tests/unit.php` and manual checklist on both phone and desktop.

### Open questions before implementing
- Language: Filipino only, or Filipino + Hiligaynon (Bacolod/Brgy. Estefania)?
- Apply Phase 1 to main portal only, or also adapt the clearance-only capstone?
- Start with Phase 1 step-by-step form + bilingual copy?

## Implemented — Low Digital Literacy Phase 1 + Phase 2 (2026-12-22)

Approved plan: `docs/LOW_DIGITAL_LITERACY_PLAN.md` (English + Filipino,
main portal first, Phase 1 then Phase 2 excluding SMS, then Phase 3 test).

### Main portal (`kilo-work`) changes
- `assets/portal.css` + `assets/portal.js` (new): shared language
  (`Bilingual | English | Filipino`) and text-size (`A- / A+`) controls,
  saved in localStorage (`bdrs_lang`, `bdrs_textsize`); bilingual label
  helpers; focus-visible outlines; 320px adjustments.
- `index.html`: 3-step form (Document → Your details → Review & submit) with
  progress indicator, Back/Next, per-step validation; document type and sex as
  large choice cards; plain-language document descriptions; "Not sure which
  document?" helper; bilingual labels/hints/messages; inline field errors +
  summary + focus first invalid field; live age check; opt-in "Reuse my
  previous details on this device" (localStorage `bdrs_saved_details`, clear
  button, shared-device warning); success screen with big reference number,
  Copy button, QR, prefilled Track link, next steps, and printable paper claim
  stub (`Print / Save claim stub`); privacy-safe help card (links existing
  office status, no contact number, paper fallback).
- `track.php`: bilingual UI, text-size toggle, reference format example and
  input normalization (uppercase, strip spaces), "Where do I find my reference
  number?" help, opt-in "Remember on this device" (localStorage
  `bdrs_saved_track`) with "Forget saved data", shared-device warning, copy
  reference button, help card with paper claim stub note.
- `config/requests.php` (new): shared request rules + validation + creation
  (used by public API and staff walk-in form); `api/submit-request.php` now
  uses it (same response shape + optional `errors` map).
- `staff/new-request.php` (new): staff walk-in/assisted encoding form with
  consent confirmation; creates request and opens printable claim stub.
- `staff/claim-stub.php` (new): printable claim stub with QR, reference, name,
  document, status, date, office status, bilingual instructions; used for
  walk-ins and reprints.
- `staff/dashboard.php`: added "+ New walk-in request" and "Print flyer"
  links, and "Print claim stub" link on every request card.
- `flyer.php` (new): printable one-page bilingual "Paano Mag-request / How to
  Request" flyer with portal QR code for barangay hall / purok boards.
- `tests/unit.php`: added 10 checks for shared request validation (valid
  request, middle-name normalization, age, consent, business/Other details,
  purpose/sex/length rules).
- `docs/USABILITY_TEST.md` (new): Phase 3 test plan, observation checklist,
  short Filipino/English feedback form, top-3 fix template.

### Verification
- `php -l` on all PHP files: no syntax errors.
- `php tests/unit.php`: all checks pass.
- Inline JS syntax checked with `node --check`: pass.
- QR codes on the success screen, printable claim stub, and staff claim stub
  now encode the absolute Track URL with `?ref=` prefilled (last name still
  required), so scanning opens Track Request directly.
- No database migration needed or run.
- Deployed to main `/htdocs` on 2026-12-22 (deploy completed); not yet ported to
  `capstone-clearance` (plan says port after the main portal is tested).

## Admin database upgrade page (2026-12-22)
- Added `staff/db-upgrade.php` (admin-only) because the live InfinityFree DB cannot be
  reached from this device (`sql105.infinityfree.com` does not resolve; free hosting blocks
  remote MySQL), so the migration could not be applied locally.
- It lists every expected table, column, and index from `docs/MIGRATION.md`/`schema.sql`
  with Applied / Missing / Blocked status, then applies only the missing additive
  statements after a typed `UPGRADE` confirmation + CSRF token. It never drops, renames, or
  truncates anything, and is idempotent (duplicate column/key is treated as already present).
- Detection uses direct `SHOW TABLES` / `SHOW COLUMNS` / `SHOW INDEX` queries rather than
  `db_table_columns()`, because that helper caches per request and would report stale state
  after the upgrade.
- Successful runs are written to the activity log. Linked from `staff/admin.php`
  ("Database Upgrade").
- `docs/MIGRATION.md` gained "Option B — run it from the app" with the same steps.
- `deploy.sh` now also excludes `EXECUTION_STATUS.md` and `WORK_BREAKDOWN.md`.
- Added workspace-root `WORK_BREAKDOWN.md` splitting the remaining work into tracks 0–3 with
  owners, dependencies, and the open decision queue.
- Verification: `php -l` clean; `php tests/unit.php` all checks pass. No migration run.

## Phase 4 slice 1 — 1A + 1B + survey link + edit-certificate fix (2026-12-23)

Implemented on `main` branch `kilo-work`; **not deployed yet**. No schema change in this slice.

### 1A — Consent on step 1 + versioned privacy notice
- `index.html`: privacy consent checkbox moved from step 3 to the end of step 1; step 3 now shows a bilingual reminder with a link to `privacy.php`; JS `validateStep(1)` checks consent, `stepForField("consent")` returns 1. Step 1 also has a collapsible "How long does processing take?" card filled live from `api/portal-info.php` (configured per-document days), and the consent label shows the configured notice version (`Privacy Notice v1.0`).
- `config/settings.php`: new settings `privacy_notice_version` (default `"1.0"`, max 20 chars) and `privacy_notice_effective` (optional valid `YYYY-MM-DD`).
- `config/requests.php`: `request_create()` reads `privacy_notice_version` from settings instead of hard-coding `"1.0"`.
- `privacy.php`: shows configured version + effective date; retention text clarified (process/release + records-retention schedule); reads settings when DB is available, falls back to 1.0.
- `staff/settings.php`: admin fields for notice version + effective date.
- `api/submit-request.php`: returns `privacy_notice_version` in the success JSON.

### 1B — Processing-time targets (Citizen's Charter)
- New `config/processing.php`: per-document working days, working-day calendar (`office_workdays`, default Mon–Fri), holiday closures (`office_holidays`, one `YYYY-MM-DD` per line), `processing_target_date()`, `processing_target_info()`, `processing_is_overdue()`, bilingual labels. Zero days = same day.
- `config/settings.php` + `staff/settings.php`: settings `processing_days_<type>` (0–30), `office_workdays[]` checkboxes, `office_holidays` textarea; defaults 1 day except business 2 days.
- `api/portal-info.php` (new): public read-only JSON with `privacy_notice_version`, `processing_targets` (per document: days + bilingual label), `survey_url`.
- `api/submit-request.php`: success JSON includes `processing_days`, `processing_target_date`, `processing_target_display`, `processing_target_en`, `processing_target_fil`, `survey_url`.
- `index.html`: success screen shows target release line (bilingual).
- `track.php`: shows target release line and flags overdue pending requests.
- `staff/claim-stub.php`: adds "Target release / Target na paglabas" row.
- `staff/dashboard.php`: each request card shows target release; overdue pending requests highlighted `.req-target.overdue`; loads settings via `get_settings()`.

### Survey link button
- Setting `survey_url` (optional, must be valid `https://`, max 300 chars, no user/pass).
- Button "Help us improve: short survey" appears on the submit success screen (JS) and on the Track Request result (`track.php`), opens in a new tab with `rel="noopener"`, hidden when setting is blank. No resident data sent.
- Added `docs/SURVEY_PLAN.md`: tool comparison (Google Forms recommended), link placement, 14-question anonymous survey covering ease/usability, benefit/significance, privacy understanding, analysis plan, privacy/ethics notes.
- Optional next: QR on `flyer.php` and `staff/claim-stub.php`.

### Edit-certificate bug fix (`staff/edit-certificate.php`)
- Root cause 1: after Preview/validation error the form re-rendered DB `$r` values, losing edits; `reason` input had no `value` attribute so Preview cleared it.
- Fix: preserve posted `$first/$middle/$last/$sex/$birthdate/$address/$purpose/$details/$reason` on POST; reason input now has `value="<?= $reasonVal ?>"` and `required`; sex options use posted value.
- Root cause 2 (save error): `certificate_edits` table not yet created on live DB. Save error now says to run Staff accounts → Database Upgrade instead of generic failure (detects empty `db_table_columns($pdo, "certificate_edits")`). Requires `config/schema.php` include added.

### Verification
- `php -l` on all PHP files: clean.
- `php tests/unit.php`: all checks pass, including new tests for privacy settings, survey URL (https required), processing days bounds, workdays/holidays, weekend/holiday skipping, zero-day same-day target, overdue vs approved, bilingual labels.
- Inline `<script>` blocks in `index.html`: `node --check` OK (2 scripts).
- Estimated live verification steps after deploy + DB upgrade: submit a request, confirm target date (skip weekend/holiday), check Track page target/overdue line, set a survey URL in settings and confirm both buttons, preview/save a certificate edit.

## Phase 1 capstone safety notices + UI audit (2026-12-23)

- Kilo one-shot task (`c6f973a`) updated public capstone notices to include
  "Do not enter real personal information." on `index.html`, `track.php`,
  `verify.php`, `staff/login.php`, `privacy.php` (new visible notice box +
  section 1), and `flyer.php`; bilingual EN/FIL preserved where present.
  Added `docs/CAPSTONE_UI_AUDIT.md`.
- OpenCode review (`02bfd8e`, `7076487`):
  - Confirmed tracked `staff/seal.png` / `staff/bagong.png` are placeholder
    graphics, not real seals; live `/htdocs/staff/seal.png` and `bagong.png`
    were verified as 0 bytes.
  - Added `@filesize($path) > 0` guard in `config/certificate_render.php`
    `certificate_logo()` so empty images fall back to text placeholders.
  - Reconciled the audit doc with findings: real-sounding default barangay
    identity/contact/motto (`config/settings.php:10-14`), default captain name
    (`:15`), personal contact name/email in `privacy.php:104-105`,
    `app_base_url` request-host fallback (`config/settings.php:23`), optional
    secondary caption wording, no tracked Google verification file, and
    hardcoded dummy auth hash (not a credential).
- Kilo's interactive session later committed `4f1d8a6` revising only the audit
  doc; superseded in the main repo by `7076487`. Proot clone reset to main
  while preserving its modified `.kilo/kilo.jsonc` and untracked `KILO_TASK.md`.
- Checks: `php -l` clean on all PHP files; `php tests/unit.php` passes;
  `git diff --check` clean.
- NOT deployed yet (pushed to `origin/kilo-work` only). Pending User/Rico
  decisions: neutralize defaults/live demo data after backup; provide generic
  privacy contact name/email; confirm `app_base_url`/QR wording; confirm GSC
  verification; approve deploying the Phase 1 notice/renderer files.
- Live DB unchanged (19 requests: 18 approved, 1 pending). Retention
  archive-only mode and S5 fees/OR/exemptions are still not implemented.

## Phase 1 capstone deploy + demo data reset (2026-12-23)

- Backed up live copies of the 7 Phase 1 files (`index.html`, `track.php`, `verify.php`, `staff/login.php`, `privacy.php`, `flyer.php`, `config/certificate_render.php`) to `~/backups/phase1-live-files-20261223-131054` (all matched commit `411ee34` before overwrite).
- Deployed the 7 files via curl/ftplib temp-upload + size-verify + rename. Live verified with JS-challenge cookie: all six public pages return 200 and include "Do not enter real personal information." (index.html, track.php, verify.php, staff/login.php, privacy.php, flyer.php). `config/certificate_render.php` remote size verified (11970 -> later 11961 after Phase 1 cleanup).
- Backed up live DB to `~/backups/db/barangay-main-db-backup-20261223-133346.sql` (46,167 bytes, mode 600, outside repo; full SQL dump verified: 8 CREATE TABLE, 19 requests, 2 staff, 79 logs, 0 settings, 4 certificate_edits, 27 rate_limits, 0 tombstones).
- Replaced live demo data via one-time token-protected temporary endpoint (deleted immediately after use; no token in repo):
  - Settings upserted: `barangay_name=Barangay Sample`, `city=Sample City`, `address_line=Barangay Sample, Sample City 0000, Philippines`, `contact_numbers=000 - 000 - 0000; 000 - 000 - 0001`, `motto=Serbisyo Para sa Lahat`, `captain_name=Sample Punong Barangay`, `app_base_url=https://indigencyportal.infinityfreeapp.com`, `watermark_enabled=1`.
  - Requests replaced with 19 fake rows (18 approved, 1 pending; 17 online, 2 walk-in; document types: indigency 4, clearance 4, residency 4, business 3, good_moral 2, jobseeker 1, cedula 1; surname `Sample`; reference format `IND-202612DD-SMPLXX`). Old `certificate_edits` (4) and `rate_limits` (27) cleared; logs (79), staff (2), office_status (1), tombstones (0) left unchanged.
- Code defaults/fallbacks updated (`config/settings.php`, `config/certificate_render.php`, `staff/certificate.php`, `flyer.php`), privacy contact changed to `Capstone Project Team` / `coding1234.e@gmail.com` (`privacy.php`), tests/docs updated. Live backups of these 5 files saved to `~/backups/phase1-code-live-*` before upload; remote sizes verified. Live privacy/flyer/track checks passed (`IND-20261201-SMPL01` + last name `Sample` shows Certificate of Indigency / Approved).
- FTP upload caveat remains: first upload attempt often stores 0 bytes; temp-upload retry + size verify + rename works reliably. `lftp` mirror avoided.
- Phase 1 complete; ready for Phase 2 live verification. Remaining S5 fees/OR/exemptions and retention archive-only still not implemented.

## Phase 2 live verification + certificate fixes (2026-12-23)

Deployed to main `/htdocs` and verified live. Backups before overwrite: `~/backups/phase2-fixes-20261223/` (live `config/database.php`, `config/certificate_render.php`, `staff/certificate.php`, `staff/edit-certificate.php`, `staff/auth.php`, `config/settings.php`; live QR lib matched repo HEAD; live logos were 0-byte files). Live `config/database.php` is gitignored and remains untracked — never commit it.

### Fixes
- **Blank certificate QR**: `assets/vendor/qrcode.min.js` qrcodejs 1.0.0 has a truncated version-15 High RS block entry (`[11,36,12]`); fixed to `[11,36,12,7,37,13]` and updated README SHA-256. Certificate QR now uses 300px canvas + `CorrectLevel.M` and loads `qrcode.min.js?v=2`. Live library matches local; Node render with live lib + live 193-char verification URL paints 3249 modules (57x57) on 300x300 with no overflow; live QR URLs verify. Added unit regression check.
- **Duplicate "Sample City" in address**: shared `config/certificate_render.php` and `staff/certificate.php` now append barangay/city only if not already present. Verified `Purok 1, Barangay Sample, Sample City` prints once; short addresses still get append.
- **Logo caption**: secondary placeholder text changed from "Bagong Pilipinas" to "Logo". Live `staff/seal.png` (600x600, 22,813 bytes after server image processing) and `staff/bagong.png` (600x300, 10,574 bytes) are valid PNGs, HTTP 200, and render as images (no `.logo.empty`).
- **Timestamps +390s ahead**: DB host clock drifted ahead of PHP/Manila. Added per-session `SET timestamp = time()` after timezone setup in ignored live `config/database.php` and tracked `config/database.example.php`. Live DB-vs-PHP diff is 0s; new assisted/approve/edit/revoke/logout timestamps match Asia/Manila. Old skewed audit rows were not rewritten (hash chain).
- **Edit-certificate save failure**: `staff/edit-certificate.php` redirect/saved guard added, and root cause fixed in `staff/auth.php` (`make_log_table`) + `config/settings.php` (`settings_table`): no-op `CREATE TABLE IF NOT EXISTS` inside the edit transaction caused an implicit MySQL/MariaDB commit, making the later `commit()` throw after data was written. Both now check `SHOW TABLES` first and only run DDL when the table is missing. Live POST save returns 302 `edit-certificate.php?id=...&saved=1`, shows success message, records edit/log, rotates QR; old QR shows Replaced / Outdated.

### Live verification (2026-12-23)
- Temporary walk-in request created and approved; certificate page 200 with both logo `<img>`s, `alt="Logo"`, no placeholder text, 300px `CorrectLevel.M` QR, deduped address; QR verify Valid; expiry set -> Expired, restored -> Valid; edit/save -> 302 saved; new QR Valid; old QR Replaced / Outdated; revoke -> Revoked, dashboard timestamp shown, retry rejected; logout timestamp matches Manila.
- Cleanup after tests: temp request/edits/tombstones deleted; audit chain intact (52 hashed + 78 legacy before final logout row); final DB 20 requests, 0 edits, 1 baseline tombstone; user request 21 certificate and QR still valid; temp DB endpoints and temp admin session removed.
- Live changed files match local sizes; `php -l` clean; `php tests/unit.php` all pass; `git diff --check` clean.
- Still pending visual checks: A4 print output for reports/certificates and a physical phone-camera QR scan. S5 fees/OR, capstone port, and usability testing remain pending decisions.

## 2026-12-25 — Live website read-only audit + remediation plan (AWAITING GO-AHEAD)

Audit only; no live files, DB content, or settings changed. Remote listing + downloaded live files (including live-only `config/database.php`, mode 600) saved outside repo in `~/backups/audit-live-20261225/`. Baseline: branch `kilo-work` clean/synced at `1c7d785`; all tracked PHP lint clean; `php tests/unit.php` all checks pass; `git diff --check` clean. Only public GET requests were made (the built-in `/verify.php` rate-limit counter may have incremented by one).

### Verified healthy
- Public `/`, `/index.html`, `/privacy.php`, `/track.php`, `/verify.php`, `/flyer.php`, `/staff/login.php`, `/api/portal-info.php`, `/api/office-status.php`, `/assets/portal.css`, `/assets/portal.js`, `/assets/vendor/qrcode.min.js`, `/assets/vendor/html5-qrcode.min.js`, `/staff/seal.png`, `/staff/bagong.png` all return 200; no PHP error markers; inline JS `node --check` clean; no duplicate IDs; internal links/anchors resolve.
- HTTP→HTTPS 301 works after the InfinityFree challenge; CSP/HSTS/X-Frame/X-Content-Type/Referrer-Policy/Permissions-Policy/COOP/CORP headers present; session cookie `secure; HttpOnly; SameSite=Lax`; `track.php`/`verify.php`/APIs `no-store`.
- `/config/database.php`, `/config/settings.php`, `/schema.sql` and directory listings return 403; `/.git/config` blocked; all unauthenticated staff URLs redirect to login; no temp/debug endpoints on server; only remote-only file besides expected `config/database.php` is Google verification `googlef2de662949f7f385.html` (leave).
- Live app code matches local `kilo-work` except stale `assets/vendor/README.md` + `config/database.example.php`, byte-different but visually identical placeholder PNGs, and items below. Live `config/database.php` has both `SET time_zone='+08:00'` and `SET timestamp = time()`; live `qrcode.min.js` matches patched local hash `69b1d386...`.
- Free policy live: `/api/portal-info.php` returns `free: true` + PHP 0.00 for all 7 documents; exemptions remain in API but are hidden by all-free homepage JS; privacy version 1.0 matches page.

### Findings + plan (prioritized; NOT applied)
1. **Stale-cache risk on homepage/assets (Medium):** `/index.html` and `/assets/*` are served with `Cache-Control: max-age=2592000, public, proxy-revalidate` (30 days). `index.html` changed in the S5/all-free deploy; CSS/JS are unversioned in `index.html`, `track.php`, `flyer.php`, `staff/claim-stub.php`, `staff/dashboard.php` (`certificate.php`/`edit-certificate.php` already use `?v=3`). Returning visitors can keep old HTML/JS/CSS up to 30 days after updates. Plan: back up `.htaccess` + touched pages; add `.htaccess` no-cache/revalidate for `index.html` (and HTML entry), add version query strings to `portal.css`/`portal.js`/`qrcode.min.js`/`html5-qrcode.min.js` (or lower asset max-age via `Header`); verify response headers + 200 assets live after deploy.
2. **Exposed internal file `/.kilo/kilo.jsonc` (Low-Medium hygiene):** returns 200 `{ "snapshot": false }`; `/.kilo/` listing is 403. `deploy.sh` does not exclude `.kilo/`. Plan: delete live `.kilo/kilo.jsonc` + empty dir (backup already saved); add `--exclude '(^|/)\.kilo(/|$)'` to untracked `deploy.sh`; verify 403/404. Tracked repo `.kilo/kilo.jsonc` left untouched unless user wants it untracked/ignored.
3. **Office status stale + holiday calendar (operations; needs user input):** `/api/office-status.php` says `open` / "Office is currently accepting requests." with `updated_at 2026-12-23 14:03:26`; today is 2026-12-25 (Christmas Day PH holiday). `office_holidays` default is empty (settings placeholder suggests `2026-12-25`, `2027-01-01`); if live matches, working-day targets count holidays as working days. Plan: user confirms office status/note + holiday dates; update via staff settings/office status after backup; verify API/UI + target-date skip. Holiday list is manual, not automatic.
4. **Demo/placeholder branding still live (content; needs user data or explicit demo confirmation):** public flyer shows `Barangay Sample` / `Sample City`; verify title uses `Barangay Sample`; defaults show `Sample Punong Barangay`, `SAMPLE MEMBER 1–7`, `000 - 000 - 0000`, `Barangay Sample, Sample City 0000, Philippines`; seal/Bagong images are placeholder graphics (known pending). Privacy contact is `Capstone Project Team` / `coding1234.e@gmail.com`. Plan: if official/defense-ready branding wanted, collect real profile + PNG seal/logo + privacy contact, apply via admin Profile & Branding/Settings after DB backup, upload PNGs, verify public flyer/verify/certificate; else keep demo placeholders and mark intentional.
5. **Low-priority drift/hardening:** sync live stale docs `assets/vendor/README.md` (old qrcode SHA/no patch note; actual JS patched) and `config/database.example.php` (adds `SET timestamp = time()`; live `database.php` already has it); `/staff/auth.php` direct request returns 200 empty (add guard/deny direct access); `track.php` lacks noindex/robots meta (verify.php has both); `/favicon.ico` 404 (not referenced; optional). `staff/seal.png`/`bagong.png` live bytes differ from repo but render identical placeholder PNGs (deploy.sh excludes them); no action unless replacing with real artwork. `googlef2de662949f7f385.html` is expected Google site verification; leave it.

### Awaiting user
- Go-ahead for P1/P2 fixes (cache headers/versioning, `.kilo` cleanup, low-priority sync/hardening) and decisions/data for office status + holidays and real-vs-demo branding. Deploy only after explicit go-ahead; back up outside repo first; targeted FTP temp+size-verify+atomic-replace; no SMS/payment/capstone changes.

## 2026-12-25 — Cache/versioning + hardening + official holidays + office status (DONE + DEPLOYED)

User approved cache/versioning and low-priority sync/hardening, supplied the official PH holiday scope (rest of 2026 + all of 2027), confirmed office-status notes, and directed that demo placeholders remain clearly marked as demo until real barangay data/artwork is supplied. No official names, contacts, or seal were invented.

### Implemented (commit `339688c` on `kilo-work`)
- `.htaccess`: `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` + `Pragma: no-cache` + `Expires: 0` for `.html`/`.htm`/`.php`; `Cache-Control: public, max-age=604800` for static CSS/JS/images/fonts; blocks `/.kilo/*` paths.
- Asset versioning token `20261225` on CSS/JS/QR scripts in `index.html`, `track.php`, `flyer.php`, `staff/claim-stub.php`, and `staff/dashboard.php` (certificate pages retain existing `qrcode.min.js?v=3`).
- `staff/auth.php` is include-only and returns `404` on direct HTTP access instead of an empty 200.
- `track.php` adds `X-Robots-Tag: noindex, nofollow` + `<meta name="robots" content="noindex, nofollow">`.
- New generic `favicon.ico` (placeholder document icon, not a seal) linked from `index.html`; `/favicon.ico` now returns 200 with no 404 noise.
- `config/settings.php`: `official_ph_holidays_default()` with 21 editable closures from Proclamation No. 1006, s. 2025 (rest of 2026: 2026-12-25, 2026-12-30, 2026-12-31) and Proclamation No. 1427, s. 2026 (all 2027 regular holidays + special non-working days); EDSA 2027-02-25 (special working day) excluded; Eid'l Fitr/Eid'l Adha deliberately omitted because they are proclaimed separately and can be added in Barangay Settings.
- `staff/settings.php`: holiday textarea expanded to 12 rows with hint explaining the official defaults, EDSA exclusion, Eid editability, and local closures.
- `tests/unit.php` now 182 checks (added official holiday list/dates/target skipping, cache headers, versioned assets, noindex, auth guard, favicon). `README.md`, `docs/OPERATIONS.md`, `docs/TEST_PLAN.md` updated (checks 127–137).
- Demo/placeholder branding retained and clearly marked as demo; all 7 documents remain Free (PHP 0.00) and configurable.

### Checks
- PHP lint clean on all PHP; `php tests/unit.php` all 182 checks pass; `node --check` on vendored JS clean; `git diff --check` clean.

### Backups, deploy, live data
- Pre-deploy backups outside repo at `~/backups/remediation-live-20261225/` (dirs 700, files 600): live copies of every replaced file + `.kilo/kilo.jsonc` (23 bytes) and gzip DB dump `db/predeploy.sql.gz` (13,639 bytes gzip; 59,808 bytes decompressed; 8 tables). Live `config/database.php` untouched (verified same SHA-256 as audit backup).
- Deployed 12 files via targeted FTP temp-upload → size verify → atomic replace: `.htaccess`, `config/settings.php`, `index.html`, `track.php`, `flyer.php`, `staff/auth.php`, `staff/claim-stub.php`, `staff/dashboard.php`, `staff/settings.php`, `assets/vendor/README.md`, `config/database.example.php`, `favicon.ico`. All remote sizes/SHA-256 match local; no temp/old leftovers.
- Live settings: `office_holidays` saved with the 21 official dates through the real Barangay Settings form; fresh GET showed all 21 lines.
- Live office status: set **Closed** with note `Closed – Christmas Day.` at 2026-12-25 19:37:28 Manila; `/api/office-status.php` confirms status `closed`, exact note, and `updated_at: 2026-12-25 19:37:28`.

### Live verification
- Headers: `/`, `/index.html`, `/privacy.php`, `/track.php`, `/flyer.php`, `/verify.php`, `/api/office-status.php`, `/api/portal-info.php` send `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` (30-day host default overridden); `/assets/portal.css`, `/assets/portal.js`, `/assets/vendor/qrcode.min.js`, `/assets/vendor/html5-qrcode.min.js`, `/favicon.ico` send `Cache-Control: public, max-age=604800`; `/favicon.ico` 200 `image/x-icon`.
- Hardening/sync: `/track.php` 200 with noindex header + meta; `/staff/auth.php` 404; stale docs `assets/vendor/README.md` + `config/database.example.php` synced and verified via FTP hash; `/.kilo/kilo.jsonc` unchanged and now returns 403 (live deletion still awaits explicit user OK); `/config/database.php` + `config/database.example.php` 403; unauthenticated staff pages 302 to `login.php`; all public pages/APIs 200 with no PHP errors and demo markers present; free policy still active (all 7 fees `free: true`, amount `0.00`).
- Audit chain intact: `ok: true`, 111 hashed + 78 legacy rows, head id 214; latest logs show backup download, settings update, office status update, and logout. Temp admin bootstrap and temp audit-check endpoints deleted, session logged out, local token/scripts removed, no temp leftovers.
- Docs updated with this remediation (HANDOFF, EXECUTION_STATUS, README, OPERATIONS, TEST_PLAN checks 127–137), committed/pushed to `origin/kilo-work`; proot clone synced preserving local-only files.

### Pending / notes
- **2026-12-26 office status:** the office status is manually updated in `staff/dashboard.php` (no scheduler/cron). On Saturday 2026-12-26 an admin should set **Closed** with note `Closed – Weekend.` (documented in `docs/OPERATIONS.md`). Current live note remains `Closed – Christmas Day.` for Dec 25.
- **Live `.kilo` deletion:** only `/htdocs/.kilo/kilo.jsonc` (23 bytes) was found; it was listed for approval, left untouched, and is now blocked by `.htaccess` (403). Delete only after explicit user OK; update untracked `deploy.sh` exclusion afterward.
- `.kilo` in the local repo and proot clone remains untouched (proot local-only files preserved).
- Demo branding placeholders remain intentionally; supply real barangay profile, contacts, officials, PNG seal/logo, and privacy contact before replacing them.
- Optional remaining manual visual checks: A4 certificate/reports print and physical phone-camera QR scan.

## 2026-12-26 — Minor applicants (15–17) with guardian consent (DEPLOYED + LIVE-VERIFIED)

Kilo's planning session completed `.kilo/plans/1797982084600-allow-minors.md` and the user answered all open questions; Kilo made uncommitted WIP in the proot clone then its TUI errored (`e.provider.id`) mid-task. OpenCode backed up the WIP outside the repo (`~/backups/kilo-allow-minors-wip-20261226/kilo-wip.patch` + `allow-minors-plan.md`, mode 600), applied it to main `kilo-work` (excluding `.kilo/kilo.jsonc`), and finished the implementation. Kilo boundary respected: no hosting/deploy/database migration by Kilo; OpenCode owns deploy/migration.

### Implemented (repo)
- **Server rules (`config/requests.php`)**: `request_min_ages()` = 15 for indigency/residency/good_moral/jobseeker, 18 for clearance/business/cedula; `request_min_age()` lowers clearance to 15 only when purpose is `Employment` (RA 11261 first-time jobseeking). Age computed server-side; `request_validate()` rejects ineligible minors, and for eligible 15–17 applicants requires `guardian_name`, `guardian_relationship`, `guardian_contact`, and `guardian_consent`; adult submissions clear any stray guardian fields. `request_create()` stores guardian fields + `guardian_consent_at = NOW()` only for minors; if guardian columns are missing, minor creation fails safely (`RuntimeException`), while adult requests still work (no silent drop of consent data).
- **Public form (`index.html`)**: dynamic min-age hint from `api/portal-info.php` (`min_ages`, `clearance_employment_min_age`) with fallback; guardian section shown only for eligible minors (under 18 and at/above effective min age); fields required with field-specific bilingual errors; exact bilingual consent wording; staff-verifies-consent-in-person limitation note; review step shows guardian details/consent state; guardian values preserved/cleared validation hooks.
- **Staff flow**: `staff/new-request.php` preserves guardian values on errors, adds required-field labels/hint, `guardian_consent` checkbox, and in-person verification/limitation note; `staff/dashboard.php` shows Parent/Guardian details + consent timestamp on request cards and includes guardian columns in admin request CSV when schema exists; `staff/claim-stub.php` shows guardian details for staff pickup verification (public Track/Verify do not expose them).
- **Certificates**: `config/certificate_render.php` and `staff/certificate.php` print actual age `"<N> years old, born on <date>"` for all templates with a birthdate (no `"of legal age"` for minor records); no guardian line is printed; jobseeker undertaking remains separate.
- **Migration/docs**: additive guardian columns in `schema.sql`, `staff/db-upgrade.php` (4 changes: `guardian_name` VARCHAR(100), `guardian_relationship` VARCHAR(50), `guardian_contact` VARCHAR(50), `guardian_consent_at` DATETIME NULL), and `docs/MIGRATION.md` (migration SQL, verify query, pre-migration fail-safe note); README/OPERATIONS/TEST_PLAN updated (checks 138–148).
- **Tests**: `tests/unit.php` now 203 checks, covering 15+ age matrix, clearance Employment exception, 18+ docs, 14-year-old rejection, guardian field/consent requirements and overlong values, adult clearing of stray guardian data, certificate actual age/no guardian line, homepage/staff-form/upgrade/portal-info static assertions.

### Checks
- All tracked PHP `php -l` clean; `php tests/unit.php` all 203 checks pass; inline JS `node --check` pass; `git diff --check` clean.

### Live deployment + verification (2026-12-26, after user go-ahead)
- **Backups outside repo** (`~/backups/minors-live-20261226/`, dirs 700/files 600): all 10 replaced live files under `files/` (verified identical to repo `cd9f24e`) and fresh live DB dump `db/predeploy.sql.gz` (14,014 bytes gzip, 61,197 bytes decompressed, 8 tables) downloaded through the real admin Backup page before changes. Fresh backup updated `last_backup_at` and logged `downloaded database backup`.
- **Database migration applied live**: uploaded new `staff/db-upgrade.php`, then ran Database Upgrade via temporary admin session. Result: **4 change(s) applied** (`guardian_name`, `guardian_relationship`, `guardian_contact`, `guardian_consent_at`); schema now up to date (0 missing / 0 blocked). Live `SHOW COLUMNS ... LIKE 'guardian_%'` returned all 4 columns. Upgrade logged in audit chain.
- **Files deployed** (10, targeted FTP temp upload → size + SHA-256 verify → atomic replace, retries; no lftp mirror): `api/portal-info.php`, `config/requests.php`, `config/certificate_render.php`, `index.html`, `schema.sql`, `staff/new-request.php`, `staff/db-upgrade.php`, `staff/dashboard.php`, `staff/certificate.php`, `staff/claim-stub.php`. Final FTP SHA-256 verify: all 10 match local; no `.ocnew`/`.ocold` or other temp leftovers. Docs/tests were already updated in repo commit `72636ef` but are intentionally not uploaded to `htdocs` (deploy policy excludes `docs/`, `tests/`, README).
- **Live verification passed** (38 checks after resolving two test-script false positives: a typo in the checker's Filipino string and `Privacy Notice:` matching the PHP `Notice:` regex):
  - `/api/portal-info.php` returns `min_ages` (indigency/residency/good_moral/jobseeker 15; clearance/business/cedula 18) and `clearance_employment_min_age: 15`; `/` and `/index.html` serve the updated 100,496-byte page with guardian section, exact EN/FIL consent wording, required guardian fields, dynamic min-age lookup, and in-person verification/checkbox-limitation note.
  - Live server matrix (calling deployed `request_validate()`): ages 15/16/17 allowed with guardian for indigency/residency/good_moral/jobseeker; clearance 15–17 allowed only for `Employment` and rejected for `Travel`; business/cedula rejected for 15–17; age 14 rejected; minor missing guardian fields returns all 4 guardian errors; minor with fields but no consent returns `guardian_consent` error; adult 18 business/clearance accepted with stray guardian data cleared.
  - Public `/api/submit-request.php`: missing guardian rejected 422 (4 guardian error keys); age-16 clearance Travel rejected 422; age-16 business rejected 422; valid age-16 indigency with guardian accepted (created test row); valid age-18 residency without guardian accepted (created test row).
  - Staff flow: dashboard card showed Parent/Guardian name/relationship/contact + consent timestamp; approve action succeeded; staff `claim-stub.php` showed guardian pickup details; `certificate.php` printed `16 years old, born on December 26, 2010` (actual age), no `of legal age`, and no guardian name/line; `staff/new-request.php` showed guardian fields, consent checkbox, min-age hint, and in-person confirmation/limitation note. Public pages all 200 with no PHP errors; sensitive paths (`/config/requests.php`, `/config/database.php`, `/schema.sql`, `/.kilo/kilo.jsonc`) still 403; unauthenticated staff pages redirect to login.
  - Cleanup: temp test rows deleted via token-protected temp endpoint (`deleted=2`, `remaining=[]`); final read-only check showed `test_rows_remaining=0`, `requests_total=20`, audit chain intact (`chain_ok=true`, 117 hashed + 78 legacy, head id 220, broken_id null); temporary bootstrap/matrix/cleanup/audit endpoints deleted and verified 404; admin session logged out; local temp cookies/tokens removed. Live `.kilo/kilo.jsonc` was left untouched.
- **Remaining not part of this deploy**: 2026-12-26 office status still needs manual update to `Closed` / `Closed – Weekend.` (live still shows Dec 25 note); live `.kilo/kilo.jsonc` deletion awaits explicit user OK; optional A4/phone QR visual checks remain.
- Guardian consent is checkbox + staff in-person verification; documented limitation that a checkbox alone does not prove consent.
