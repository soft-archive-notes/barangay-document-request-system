# Execution Status — Barangay Document Request System

Last updated: 2026-12-26

## DONE
- [x] Low-digital-literacy accessibility release implemented, committed (`a4968f2`), pushed, and deployed to the main site.
- [x] Phase 4 plan written: `PHASE4_GOVERNMENT_READINESS_PLAN.md`.
- [x] Work split written: `WORK_BREAKDOWN.md` (tracks 0–3, owners, dependencies, decision queue; "Execution plan for `kilo-work`" added 2026-12-23).
- [x] Admin database upgrade page built: `staff/db-upgrade.php` (commit `39ec011`), linked from `staff/admin.php`, documented in `docs/MIGRATION.md` ("Option B").
- [x] Database migration **APPLIED**: ran `staff/db-upgrade.php` with `UPGRADE` confirmation on live InfinityFree DB; DB exported first for backup. `certificate_edits` table + all additive columns/indexes applied. Certificate QR verification and certificate editing are now usable.
- [x] Phase 4 slice 1 (commits `86c1ada` + `5205d77`, pushed to `origin/kilo-work`; background deploy started 2026-12-23 but host became unreachable mid-upload — verify completion before calling it deployed):
  - [x] 1A consent moved to step 1 (+ step 3 reminder), versioned privacy notice setting shown on `privacy.php` and stored by `request_create()`.
  - [x] 1B per-document processing days + workdays + holidays; target release shown on success screen, `track.php`, claim stub, and dashboard (overdue pending highlighted); step-1 collapsible processing-times card + notice version label via new public `api/portal-info.php`.
  - [x] Survey link setting + button on success screen and Track result; `docs/SURVEY_PLAN.md`.
  - [x] `staff/edit-certificate.php` preview keeps posted values/reason; save error explains missing `certificate_edits` table.
- [x] Baseline checks: `php -l` clean on all PHP; `php tests/unit.php` all checks pass; inline JS `node --check` pass.

- [x] Phase 4 Group B core (S2 + S3) on branch `kilo-work-groupb` (based on `5205d77`, **not pushed/deployed yet**):
  - [x] Audit hash chain (`config/audit.php`, `staff/auth.php`, `staff/logs.php`) with legacy prefix handling, head hash display, CSV hashes, retention anchor.
  - [x] `requests.source` (`online`/`walk_in`) wired through `request_create()` and staff walk-in form.
  - [x] Retention page (`staff/retention.php`) + settings + admin link; purges requests + edit history, logs prefix with anchor, tombstones, rate limits; writes minimal `verification_tombstones` before verified request purge.
  - [x] Minimal-disclosure `verify.php` (Valid/Expired/Revoked/Replaced, masked name, dates, short fingerprint); admin QR revocation on dashboard; HMAC-signed QR links; expiry setting; tombstone fallback.
  - [x] One migration bundle in `schema.sql`, `docs/MIGRATION.md`, `staff/db-upgrade.php`; unit tests for new helpers/settings.

- [x] Phase 4 S4 monthly analytics + treasurer CSV on branch `kilo-work-reports` (stacked on Group B, **not pushed/deployed yet**): `config/reports.php` helpers + tests; admin `staff/reports.php` (month picker, KPI cards, source/document/equity sections with <5 suppression, printable A4 report, summary/detail/treasurer CSVs, optional fees/OR block); admin nav link; docs + `docs/TEST_PLAN.md` checks 88–94.

- [x] Phase 4 S6 white-label, backup, daily release log + QR/logo fixes — implemented, committed (`84a0588` + print-fit `fefb862`), pushed, deployed and live-verified; see 2026-12-23 S6 section below.
- [x] Phase 4 S5 fees/exemptions/OR & release flow — **IMPLEMENTED (`4454e7a`, docs `ff16a7f`), DEPLOYED to live `/htdocs`, migration applied, and live-verified 2026-12-24**:
  - [x] `config/fees.php` pure helpers: document keys/names, amount normalization/validation, bilingual exemption parser (`CODE | English | Filipino`, max 30, unique), fee schedule lookup, fee assignment validation (exempt forces `0.00` + valid code; optional OR max 40; blank amount falls back to schedule), bilingual display (assessed/waived/free/legacy not recorded), audit summary.
  - [x] `config/settings.php`: fee defaults for all 7 document types (label/amount `0.00`/Free flag) + editable default exemption examples; validation/normalization; profile export/import includes fee keys automatically.
  - [x] `staff/settings.php`: Fees, Exemptions & OR section (per-document label/amount/Free table, exemption reasons textarea, bilingual hints, no-online-payment note).
  - [x] Additive migration in `schema.sql`, `docs/MIGRATION.md`, `staff/db-upgrade.php`: `fee_amount DECIMAL(10,2) NULL`, `fee_exempt TINYINT(1) DEFAULT 0`, `exemption_code VARCHAR(40) DEFAULT ''`, `or_number VARCHAR(40) DEFAULT ''`, `released_at DATETIME NULL`, `released_by VARCHAR(50) DEFAULT ''`, `idx_requests_or_number` index.
  - [x] `staff/dashboard.php`: schema-aware `$hasFees`/`$hasReleased`; pending approval form auto-filled fee, exemption selector (auto-checks waiver), optional OR, optional "released now"; approved card collapsible Release/fee & OR editor + mark released; duplicate-OR warning listing other request refs (saves, not blocked); audit logs fee/waiver/OR/release changes; request CSV includes fee/OR/release columns when schema exists.
  - [x] Public: `api/portal-info.php` exposes fees + exemptions; `index.html` renders collapsible bilingual Fees & exemptions card, fee lines on document choices, bilingual exemptions list, fee line on printable success stub; no gateway/payment.
  - [x] `staff/claim-stub.php`, `track.php`, `staff/release-log.php` (waived PHP 0.00 — code), `staff/reports.php` (fees summary + detail CSV + formula-safe date-ranged treasurer reconciliation CSV with confirmation warning) wired.
  - [x] `tests/unit.php` now 167 checks; `docs/TEST_PLAN.md` adds S5 checks 113–126; lint/diff checks clean.
  - [x] Live deploy 2026-12-24: backed up live DB + replaced files to `~/backups/s5-live-20261224/` (outside repo; mode 600), uploaded 12 changed/new files with temp+size-verify+atomic replace retries, all remote sizes match local, no temp leftovers. Database Upgrade (`UPGRADE`) applied 7 changes (0 missing / 0 blocked / 34 applied); live `requests` schema/index verified.
  - [x] Live verification 2026-12-24: public fees/exemptions JSON + homepage card; settings invalid fee rejected and custom fee/exemption saved then restored; two temporary requests verified fee/OR approval, release time/user, duplicate-OR warning, waived flow with code/no OR, dashboard/Track/claim stub/release log, reports fee summary, detail/treasurer CSVs incl. formula-safe name and 400 invalid range; test requests deleted (20 requests), temp endpoints/session removed, audit chain intact (95 hashed + 78 legacy, head 198).
  - [x] Free-document policy (2026-12-24): user confirmed all barangay documents are free. Repo defaults now mark all 7 documents Free at PHP 0.00 (`config/settings.php`, `staff/settings.php` hint); public form shows "Document fees: all free" / no-payment note and hides exemption list when all documents are free; success stub says "no fee required". Live settings updated to Free for all documents, legacy approved rows backfilled to PHP 0.00, and live check verified public API returns `free: true` for all 7 fees. Fee table remains configurable if policy changes.

## DEPLOYED — LIVE DB MIGRATION PENDING (2026-12-23)
- [x] Slice 1 (`5205d77`) deployed and verified live: `api/portal-info.php` JSON, privacy version 1.0, dynamic step-1 processing-times card, survey mentions; survey URL blank until configured in Barangay Settings.
- [x] Group B (`47aa8f5`) + S4 reports (`1a0af34`) merged fast-forward to `kilo-work`, pushed to `origin/kilo-work`, synced to proot clone.
- [x] Deployed `1a0af34` to main `/htdocs` (lftp stalled at 0-byte `staff/dashboard.php`; recovered by stopping stalled lftp and uploading dashboard + remaining files via curl FTP temp+verify+rename retries). All changed remote files match local sizes; live home/privacy/portal-info/login/verify 200, staff pages 302 to login when unauthenticated.
- [x] **Database Upgrade applied live** (2026-12-23, screenshot): 7 changes applied, 0 missing / 0 blocked / 27 applied; DB backed up first.
- [x] Live checks (screenshots): admin nav shows Monthly Report/Data Retention/Database Upgrade; retention preview loads; Monthly Report source split active (Online 19, Walk-in 0, Unknown 0); audit chain intact (1 hashed, 78 legacy); `verify.php`/`portal-info.php` load.
- [x] Monthly Report mobile overflow fixed (`def292d`, deployed) and user-confirmed fixed on phone after refresh.
- [x] Phase 1 capstone notices + UI audit (commits `c6f973a`, `02bfd8e`, `7076487`): public pages now include "Do not enter real personal information"; `certificate_logo()` guards 0-byte seal/logo files.
- [x] Phase 1 deployed live and demo data reset (2026-12-23): 7 Phase 1 files backed up then deployed (live notices verified); live DB backed up outside repo (`~/backups/db/barangay-main-db-backup-20261223-133346.sql`) then settings replaced with Barangay Sample / Sample City / dummy phones / Serbisyo Para sa Lahat / Sample Punong Barangay / `app_base_url=https://indigencyportal.infinityfreeapp.com`; all 19 requests replaced with fake demo rows; privacy contact now Capstone Project Team + coding1234.e@gmail.com; defaults/fallbacks updated and deployed. `docs/CAPSTONE_UI_AUDIT.md` updated.
- [x] Live Phase 2 flows verified (2026-12-23): walk-in request create/approve, signed QR Valid / Expired / Revoked / Replaced, QR revoke + retry, certificate edit preview + save, dashboard/reports/logs CSV exports; temp test data cleaned up. Still to check visually: A4 print output (reports/certificate) and a physical phone-camera scan.
- [x] Slice 1 live interactions checked during Phase 2: Track target release line, survey URL set + button rendered (then reverted blank), certificate edit preview + save. See the 2026-12-23 Phase 2 certificate-fixes section below.

## 2026-12-23 — Phase 4 S6 white-label, backup, daily release log + QR/logo fixes (DONE + DEPLOYED)

- [x] Certificate QR/logo print fixes: 600×600 `CorrectLevel.L` QR with `1.55in` box + `.10in` quiet zone and visible official verify host in `config/certificate_render.php`/`staff/certificate.php`; cache-busted logo URLs (`?v=<mtime>-<hash>`); styled `.cert-sheet` preview + QR init in `staff/edit-certificate.php`.
- [x] Screenshot follow-up: tighter print spacing + `.sheet` auto-fit (`fitCertificate`, load/beforeprint) so the longer Indigency certificate QR/footer never clips at the bottom of the 8.5×13in sheet; matching preview spacing. Deployed `staff/certificate.php` (13,682 bytes) and `staff/edit-certificate.php` (17,362 bytes), live-verified approved Indigency id 21 HTML/QR/preview; unit tests now 145 checks.
- [x] Profile & Branding (`staff/profile.php`, admin): public profile JSON export/import (`barangay-portal-profile` v1) excluding secrets/internal keys/staff/resident/logs; validated PNG seal/logo uploads; helpers in `config/profile.php`.
- [x] Backup & Continuity (`staff/backup.php`, admin): streaming SQL/SQL.gz dump directly to browser (never stored in `htdocs`), action logged, `last_backup_at` reminder after 7 days; helpers in `config/backup.php`.
- [x] Daily Release Log (`staff/release-log.php`, authenticated staff): printable A4 day log with date navigation, staff/treasurer signature lines, conditional fee/exemption/OR columns; helpers in `config/release_log.php`; links added to admin nav, dashboard, reports/settings/retention/profile/backup.
- [x] Docs: `docs/WHITE_LABEL.md`, `docs/BACKUP_RESTORE.md`; README/OPERATIONS/TEST_PLAN updated (QR test #95; S6 checks #101–112); unit tests added (143 total).
- [x] Checks: PHP lint clean, `php tests/unit.php` all pass (145 checks), `git diff --check` clean.
- [x] Deployed to main `/htdocs` (15 files, sizes verified; no DB migration); live 34/34 checks passed (profile export/import validation, invalid upload rejected, backup gz stream + 8 tables, reminder update, release log rows/fallback, certificate/edit previews, logo cache-bust, unauth redirects, bad CSRF 403); temp session/endpoints removed; audit chain intact (64 hashed + 78 legacy). Live backup artifacts: pre-change file backup + test backup gz under `~/backups/s6-live-20261223/` (mode 600).
- [ ] Remaining manual visual check: A4 certificate/release-log print and physical phone QR scan (user).

## 2026-12-24 — Phase 4 S5 fees/exemptions/OR & release flow (DONE + DEPLOYED)

- [x] Deployed 12 S5 files to main `/htdocs` with target FTP temp+size-verify+replace retries; all remote sizes verified; no `.s5new`/`.s5old` leftovers. Backups: `~/backups/s5-live-20261224/files/` + `~/backups/s5-live-20261224/db/s5-predeploy.sql.gz` (48,107 bytes decompressed, 8 tables, pre-S5 schema; mode 600).
- [x] Database Upgrade applied live: typed `UPGRADE`; 0 missing / 0 blocked / 34 already applied; verified S5 columns + `idx_requests_or_number` present.
- [x] Live checks passed: portal-info fees/exemptions + homepage card; settings validation rejects bad fee, custom label/amount `123.45` + `TESTEX` exemption saved/public then restored; temporary requests verified approval fee+OR, release time/user, duplicate-OR warning, waived `RA11261` flow (PHP 0.00, no OR), claim stub/Track/dashboard/release log, reports fee summary, detail + treasurer CSV (formula-safe `'=S5LIVE2`, stable columns, reversed range 400). Temp test requests deleted (20 remain), admin session logged out, temp endpoints deleted; audit chain intact (95 hashed + 78 legacy, head 198; logs 173).
- [x] Docs updated (`HANDOFF.md`, `EXECUTION_STATUS.md`, `WORK_BREAKDOWN.md`, `PHASE4_GOVERNMENT_READINESS_PLAN.md`, `~/LOG.md`); committed/pushed to `kilo-work` and synced proot clone preserving local-only files.
- [x] Free-document policy update (2026-12-24): all documents marked Free at PHP 0.00 live, defaults updated in repo, legacy approved rows backfilled to free; public all-free display verified. Optional visual A4 print / physical phone QR check remains.

## Remaining work (see `WORK_BREAKDOWN.md`)
1. S5 fees/exemptions/OR: DONE + deployed/live-verified 2026-12-24; all documents confirmed free (PHP 0.00, Free ticked) live and default in repo; fee table remains configurable if policy changes.
2. Analytics dashboard (`staff/reports.php`) using `source` — implemented in S4; verify/monitor live.
3. Polish: white-label profile, backup page, treasurer CSV — DONE (S4 + S6 deployed); restore drill to be run periodically per `docs/BACKUP_RESTORE.md`.
4. Capstone port (Track 2): accessibility → purpose chips → rejection templates → masked verify → anonymous UX metrics.
5. Usability test + survey (30–50 respondents) → findings + fixes.

Open decisions needed: retention periods; QR expiry days; fee schedule/exemptions; capstone QR verification scope; UX metrics on main vs capstone.

## What the migration added (only if missing)

- `staff`: `status`, `session_version`, `must_change_password`,
  `last_login_at`, `password_changed_at`
- `requests`: `remarks`, `processed_by`, `processed_at`, `consent_given_at`,
  `privacy_notice_version`, `source`, `verification_code`, `captain_signatory`,
  `captain_signature_file`, `cert_document_hash`, `verification_expires_at`,
  `verification_revoked_at`, `verification_revoked_reason`, `guardian_name`,
  `guardian_relationship`, `guardian_contact`, `guardian_consent_at` (minors;
  applied live 2026-12-26), plus unique index
  `uq_requests_verification`; S5 adds `fee_amount`, `fee_exempt`,
  `exemption_code`, `or_number`, `released_at`, `released_by`, plus index
  `idx_requests_or_number` (S5 live migration applied 2026-12-24)
- `logs`: `prev_hash`, `entry_hash`
- tables: `barangay_settings`, `certificate_edits`, `verification_tombstones`,
  `office_status`, `logs`, `rate_limits`

Nothing is dropped, renamed, or truncated. Re-running is safe: applied items are
skipped, and a duplicate-column/key error is treated as "already present".

## Notes

- Live phpMyAdmin previously reported `#1060 Duplicate column name
  'consent_given_at'`, so that column already exists there — the page skips it.
- After the migration, do `docs/MIGRATION.md` section 4 (official site URL,
  signature upload, QR scan test).
- Never edit `deploy.sh` while a deploy is running; it corrupts the running
  script (this happened to the 12:01 deploy on 2026-12-22).

## 2026-12-23 — Phase 4 slice 1 (1A + 1B + survey link + edit-certificate fix)

DONE on `kilo-work` (pushed, NOT deployed):
- [x] 1A: consent moved to step 1 (+ step 3 reminder), versioned privacy notice setting shown on `privacy.php` and stored in `request_create()`.
- [x] 1B: per-document processing days + workdays + holidays; target release shown on success screen, `track.php`, claim stub, dashboard (overdue highlighted).
- [x] Survey link setting + button on success screen and Track result; `docs/SURVEY_PLAN.md`.
- [x] `staff/edit-certificate.php`: preview keeps posted values/reason; save error explains missing `certificate_edits` table.
- [x] `WORK_BREAKDOWN.md`: execution plan for `kilo-work` (streams S1–S6, action checklist, course).
- [x] Checks: `php -l` clean, `php tests/unit.php` pass, inline JS `node --check` pass.

NEXT:
1. Finish/verify `5205d77` deploy when host returns; verify live target release line, Track page, survey button, certificate edit preview + save.
2. Fast-forward Group B (`kilo-work-groupb` → `kilo-work`), push, deploy when host stable, run Database Upgrade, verify audit chain/retention/QR.
3. S5 fees/OR after decisions; S4 analytics; then capstone port (Track 2).

## 2026-12-23 — Phase 4 Group B core (S2 + S3) implemented on worktree branch

DONE on `kilo-work-groupb` (not pushed/deployed; never touched main working tree while `5205d77` deploy ran):
- [x] Audit hash chain: `config/audit.php`, `log_action()` chain append with transaction/lock, legacy prefix + retention anchor verification, Logs page status/head hash/CSV hashes.
- [x] Source column `online`/`walk_in`.
- [x] Retention: `staff/retention.php` + settings + admin link; requests + certificate_edits, logs prefix + anchor, tombstones, rate limits; tombstone guard before verified request purge.
- [x] Minimal QR: masked verify page with Valid/Expired/Revoked/Replaced; HMAC-signed QR; expiry setting; admin revoke with reason; tombstone fallback after purge.
- [x] Migration bundle updated together: `schema.sql`, `docs/MIGRATION.md`, `staff/db-upgrade.php`.
- [x] Checks: all PHP lint clean, `php tests/unit.php` all pass, `git diff --check` clean.

BLOCKED/NOTES:
- Background deploy of `5205d77` stalled because InfinityFree host became unreachable during upload (index/privacy transferred; track retrying). Check deploy log and host reachability before retrying; do not edit `deploy.sh` mid-run.
- Live DB has NOT been upgraded for Group B yet; fees/OR deferred to S5 pending decisions.

## 2026-12-23 — Phase 2 live verification + certificate fixes (deployed)

Backups before overwrite: `~/backups/phase2-fixes-20261223/` (live `database.php`, `certificate_render.php`, `certificate.php`, `edit-certificate.php`, `auth.php`, `settings.php`; live QR lib matched repo HEAD; live logos were 0 bytes). Live `config/database.php` remains untracked/gitignored; never commit it.

- [x] **Certificate QR blank fixed**: vendored `assets/vendor/qrcode.min.js` version-15 High RS block entry corrected (`[11,36,12]` -> `[11,36,12,7,37,13]`; README SHA-256 updated). Certificate QR now uses a 300px canvas with `CorrectLevel.M` and loads `qrcode.min.js?v=2`. Live library matches local; Node check with live library + live 193-char verification URL paints 3249 modules (57x57) on 300x300 canvas with no overflow; certificate QR URLs verify on live. Added unit regression check.
- [x] **Address duplication fixed**: shared renderer and `staff/certificate.php` now append barangay/city only when not already in the address. Verified live `Purok 1, Barangay Sample, Sample City` prints once; short addresses still get barangay/city appended.
- [x] **Labels/logos fixed**: secondary caption is now `Logo` (no "Bagong Pilipinas" placeholder). Live `staff/seal.png` (600x600, 22,813 bytes after host image processing) and `staff/bagong.png` (600x300, 10,574 bytes) are valid PNGs, HTTP 200, and render as `<img>` elements with no `.logo.empty` placeholder.
- [x] **Timestamps fixed**: live DB host clock was +390s ahead of PHP/Asia-Manila. Added per-session `SET timestamp = time()` after timezone setup in ignored live `config/database.php` and tracked `config/database.example.php`. Live DB-vs-PHP diff is now 0s; new assisted/approve/edit/revoke/logout log and revoke timestamps match Manila time. Historical skew remains in old audit rows and was not rewritten (hash chain).
- [x] **Edit-certificate save fixed** (`staff/edit-certificate.php` + `staff/auth.php` + `config/settings.php`): root cause was `make_log_table()` running `CREATE TABLE IF NOT EXISTS logs` inside the edit transaction; MySQL/MariaDB implicitly commits DDL, so the later `commit()` failed after data had been written. `make_log_table()` and `settings_table()` now check `SHOW TABLES` first and only run DDL when the table is missing. POST save now returns 302 to `edit-certificate.php?id=...&saved=1` (no post-commit body render), shows the saved message, records edit history/log, and atomically rotates the QR code; old QR shows Replaced / Outdated.
- [x] **Live regression**: temporary walk-in request created/approved; expiry set -> verify `Expired`, restored -> `Valid`; edit/save -> 302; new QR `Valid`; old QR `Replaced / Outdated`; revoke -> `Revoked`, dashboard timestamp shown, retry rejected; logout. Temp request/edits/tombstones removed afterward; audit chain intact (52 hashed + 78 legacy rows before final logout log); final DB 20 requests, 0 edits, 1 baseline tombstone; user request 21 certificate/QR still valid; all temp endpoints and temp admin session removed.
- [x] **Deployment checks**: changed live files match local sizes; PHP lint clean; `php tests/unit.php` all checks pass; `git diff --check` clean.

Remaining Phase 2 polish: visually check A4 print output and a physical phone-camera QR scan. No SMS. S5 fees/exemptions/OR, capstone port, and usability testing remain pending decisions/work.

## 2026-12-25 — Live website read-only audit + remediation plan (AWAITING GO-AHEAD)

DONE (read-only; no live files/DB/settings changed; remote listing + live file backups saved mode 600 outside repo at `~/backups/audit-live-20261225/`):
- [x] Baseline: `kilo-work` clean at `1c7d785`; tracked PHP lint clean; `php tests/unit.php` all pass; `git diff --check` clean; live file inventory (55 files) compared to local; inline JS `node --check` clean.
- [x] Public audit: home/index/privacy/track/verify/flyer/staff-login/APIs/assets return 200, no PHP errors, links/anchors resolve, free-policy API/UI active, JS/AJAX endpoints behave (submit-request GET 405 JSON), invalid certificate shows generic message, track input escaped, HTTPS 301 after challenge, security headers + cookie flags present.
- [x] Exposure checks: `/config/database.php`, `/config/settings.php`, `/schema.sql`, directory listings 403; `/.git/config` blocked; unauthenticated staff pages redirect to login; no temp endpoints; live app code matches local except drift noted.
- [x] Findings recorded in HANDOFF (2026-12-25 section): (1) `index.html`/assets cached 30 days, assets unversioned; (2) `/.kilo/kilo.jsonc` public 200 + deploy.sh lacks `.kilo` exclusion; (3) office status Open with stale 2026-12-23 timestamp on holiday, `office_holidays` default empty (verify/configure); (4) placeholder branding (`Barangay Sample`/`Sample City`/officials/phones/seal/logo) still live — needs user data or confirm demo; (5) low-priority docs drift (`assets/vendor/README.md`, `config/database.example.php`), `/staff/auth.php` empty 200, `track.php` no noindex, favicon 404, images byte-diff but visually identical placeholders.
- [x] User approved P1/P2 remediation (cache/versioning + low-priority hardening), supplied official PH holiday scope (rest of 2026 via Proclamation 1006 + all 2027 via Proclamation 1427), office status notes (`Closed – Christmas Day.` / `Closed – Weekend.`), and confirmed demo placeholders remain clearly marked as demo; implemented, deployed, and live-verified 2026-12-25 — see section below.

## 2026-12-25 — Cache/versioning + hardening + official holidays + office status (DONE + DEPLOYED)

- [x] Implemented commit `339688c` on `kilo-work`: `.htaccess` no-store HTML/PHP + 7-day static asset cache + `.kilo` deny; `?v=20261225` asset versions in `index.html`, `track.php`, `flyer.php`, `staff/claim-stub.php`, `staff/dashboard.php`; `staff/auth.php` direct-access 404 guard; `track.php` noindex header/meta; generic placeholder `favicon.ico`; 21 editable official PH holiday defaults (2026-12-25, 12-30, 12-31 + 2027 regular/special non-working days; EDSA 2027-02-25 excluded; Eid dates separately proclaimed/editable); settings hint; README/OPERATIONS/TEST_PLAN updates.
- [x] Tests: 182 unit checks pass (holiday defaults/target skipping, cache headers, asset versioning, track noindex, staff auth guard, favicon), all PHP lint clean, vendored JS `node --check` clean, `git diff --check` clean.
- [x] Backups outside repo (`~/backups/remediation-live-20261225/`, dirs 700/files 600): live copies of all replaced files + `.kilo/kilo.jsonc` + `db/predeploy.sql.gz` (13,639 bytes gzip / 59,808 decompressed; 8 tables). Live `config/database.php` untouched (hash matches audit backup).
- [x] Deployed 12 files via targeted FTP temp-upload + size verify + atomic replace; all remote sizes/SHA-256 match; no temp leftovers. `.htaccess`, config, pages, helper, favicon, and stale docs (`assets/vendor/README.md`, `config/database.example.php`) live.
- [x] Live data: `office_holidays` saved with 21 dates via real Barangay Settings form and verified on fresh GET; office status set **Closed** / `Closed – Christmas Day.` at 2026-12-25 19:37:28 Manila, verified in `/api/office-status.php`.
- [x] Live verification: HTML/PHP no-store overriding 30-day host cache; static assets `public, max-age=604800`; versioned assets + `/favicon.ico` 200; `/track.php` noindex header/meta; `/staff/auth.php` 404; `/.kilo/kilo.jsonc` still present/unchanged but blocked 403; `/config/database.php` 403; public pages/APIs 200 no PHP errors; staff pages 302 to login; all 7 fees `free: true`/PHP 0.00; demo markers present. Audit chain intact (`ok: true`, 111 hashed + 78 legacy, head 214; latest actions backup/settings/office-status/logout). Temp admin/audit endpoints deleted, session logged out, local tokens/scripts removed.
- [ ] Pending: on 2026-12-26 admin manually set office status **Closed** with note `Closed – Weekend.` (no scheduler/cron; documented in `docs/OPERATIONS.md`).
- [ ] Pending explicit user OK to delete live `/htdocs/.kilo/kilo.jsonc` (23 bytes; listed, backed up, left untouched; now 403 via `.htaccess`); then add `.kilo` exclusion to untracked `deploy.sh`.
- [x] Demo placeholders remain intentionally marked as demo; no official names, contacts, or seal fabricated. Optional visual A4/phone QR checks remain.

## 2026-12-26 — Minor applicants (15–17) with guardian consent (DEPLOYED + LIVE-VERIFIED)

- [x] Picked up Kilo's allow-minors WIP (backed up patch + plan outside repo at `~/backups/kilo-allow-minors-wip-20261226/`, mode 600) and applied to main `kilo-work` excluding `.kilo/kilo.jsonc`; completed implementation per user's clarified rules.
- [x] Server rules (`config/requests.php`): min age 15; Indigency/Residency/Good Moral/Jobseeker 15+; Clearance 15–17 only for purpose `Employment` (first-time jobseeking), otherwise 18+; Business/Cedula 18+. Age computed server-side. Eligible minors require `guardian_name`, `guardian_relationship`, `guardian_contact`, and `guardian_consent`; adults clear stray guardian data. `request_create()` saves guardian fields + `guardian_consent_at = NOW()` only for minors and fails safely if guardian columns are missing.
- [x] Public form (`index.html`): dynamic min ages from `api/portal-info.php` (`min_ages`, `clearance_employment_min_age`), guardian section only for eligible minors, bilingual field errors, exact consent wording, review summary, in-person verification/checkbox limitation note.
- [x] Staff/certificates: `staff/new-request.php` guardian persistence/consent checkbox/hint; `staff/dashboard.php` guardian display + admin CSV columns; `staff/claim-stub.php` guardian display; `config/certificate_render.php` + `staff/certificate.php` print actual age with no guardian line; public Track/Verify unchanged (no guardian exposure).
- [x] Additive migration + docs: 4 guardian columns in `schema.sql`, `staff/db-upgrade.php`, `docs/MIGRATION.md`; README/OPERATIONS/TEST_PLAN updated (checks 138–148).
- [x] Tests/checks: all tracked PHP lint clean; `php tests/unit.php` all 203 checks pass; inline JS `node --check` pass; `git diff --check` clean.
- [x] **Deployed live 2026-12-26 after user go-ahead**: backups outside repo `~/backups/minors-live-20261226/` (`files/` 10 live files identical to `cd9f24e`; `db/predeploy.sql.gz` 14,014 bytes gzip / 61,197 bytes decompressed, 8 tables; dirs 700/files 600). Database Upgrade applied **4 changes** (`guardian_name`, `guardian_relationship`, `guardian_contact`, `guardian_consent_at`), schema up to date. Deployed 10 files via targeted FTP temp+size+SHA-256+atomic replace; all 10 remote hashes match local; no temp leftovers. Docs/tests remain repo-only per deploy exclusions.
- [x] **Live verification passed** (38 checks; two initial checker false positives rechecked): portal-info min_ages matrix + clearance Employment 15; homepage guardian section/exact EN+FIL wording/dynamic min ages/limitation note; live server validation matrix (15–17 allowed for indigency/residency/good_moral/jobseeker, clearance Employment only, business/cedula 18+, age 14 rejected, guardian fields+consent required, adult stray guardian cleared); public API rejects missing guardian/clearance Travel/business minor with 422 and accepts valid minor indigency + adult residency; staff dashboard shows guardian data + approve works; claim stub shows guardian pickup details; certificate prints actual age `16 years old, born on December 26, 2010` with no guardian line; staff new-request guardian fields/consent/hint; public pages 200 no PHP errors; sensitive paths still 403.
- [x] **Cleanup/final check**: temp test requests deleted (`deleted=2`, `remaining=[]`); final audit endpoint reported `test_rows_remaining=0`, `requests_total=20`, audit chain intact (`chain_ok=true`, 117 hashed + 78 legacy, head id 220, broken_id null); temp endpoints deleted and 404; admin logged out; local temp cookies/tokens removed; `.kilo/kilo.jsonc` untouched.
- [ ] Previous pending ops: manually set 2026-12-26 office status Closed / `Closed – Weekend.`; live `.kilo/kilo.jsonc` deletion awaits explicit user OK.
