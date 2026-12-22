# Execution Status — Barangay Document Request System

Last updated: 2026-12-23

## DONE
- [x] Low-digital-literacy accessibility release implemented, committed (`a4968f2`), pushed, and deployed to the main site.
- [x] Phase 4 plan written: `PHASE4_GOVERNMENT_READINESS_PLAN.md`.
- [x] Work split written: `WORK_BREAKDOWN.md` (tracks 0–3, owners, dependencies, decision queue; "Execution plan for `kilo-work`" added 2026-12-23).
- [x] Admin database upgrade page built: `staff/db-upgrade.php` (commit `39ec011`), linked from `staff/admin.php`, documented in `docs/MIGRATION.md` ("Option B").
- [x] Database migration **APPLIED**: ran `staff/db-upgrade.php` with `UPGRADE` confirmation on live InfinityFree DB; DB exported first for backup. `certificate_edits` table + all additive columns/indexes applied. Certificate QR verification and certificate editing are now usable.
- [x] Phase 4 slice 1 (commit `86c1ada`, pushed to `origin/kilo-work`, **NOT deployed yet**):
  - [x] 1A consent moved to step 1 (+ step 3 reminder), versioned privacy notice setting shown on `privacy.php` and stored by `request_create()`.
  - [x] 1B per-document processing days + workdays + holidays; target release shown on success screen, `track.php`, claim stub, and dashboard (overdue pending highlighted); step-1 collapsible processing-times card + notice version label via new public `api/portal-info.php`.
  - [x] Survey link setting + button on success screen and Track result; `docs/SURVEY_PLAN.md`.
  - [x] `staff/edit-certificate.php` preview keeps posted values/reason; save error explains missing `certificate_edits` table.
- [x] Baseline checks: `php -l` clean on all PHP; `php tests/unit.php` all checks pass; inline JS `node --check` pass.

## NOT DEPLOYED YET
- [ ] Deploy `86c1ada` to the main site (no new schema needed; migration already applied).
- [ ] Verify live: target release line (weekends/holidays), Track page, survey button, certificate edit preview + save.

## Remaining work (see `WORK_BREAKDOWN.md`)
1. Group B bundle (one migration, one deploy): audit hash chain, request source, retention/purge + tombstones, minimal-disclosure QR with expiry/revocation, fees/exemptions/OR.
2. Analytics dashboard (`staff/reports.php`).
3. Polish: white-label profile, backup page, daily release log, treasurer CSV.
4. Capstone port (Track 2): accessibility → purpose chips → rejection templates → masked verify → anonymous UX metrics.
5. Usability test + survey (30–50 respondents) → findings + fixes.

Open decisions needed: retention periods; QR expiry days; fee schedule/exemptions; capstone QR verification scope; UX metrics on main vs capstone.

## What the migration added (only if missing)

- `staff`: `status`, `session_version`, `must_change_password`,
  `last_login_at`, `password_changed_at`
- `requests`: `remarks`, `processed_by`, `processed_at`, `consent_given_at`,
  `privacy_notice_version`, `verification_code`, `captain_signatory`,
  `captain_signature_file`, `cert_document_hash`, plus unique index
  `uq_requests_verification`
- tables: `barangay_settings`, `certificate_edits`, `office_status`, `logs`,
  `rate_limits`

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
1. User go-ahead to deploy `kilo-work` (no new schema required; Database Upgrade already applied on live DB).
2. Verify live: target release line, Track page, survey button, certificate edit preview + save.
3. Then S2/S3 (Group B migration bundle) on `kilo-work`, then capstone port (Track 2).
