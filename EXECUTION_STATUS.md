# Execution Status — Barangay Document Request System

Last updated: 2026-12-22

## DONE
- [x] Low-digital-literacy accessibility release implemented, committed (`a4968f2`), pushed, and deployed to the main site.
- [x] Phase 4 plan written: `PHASE4_GOVERNMENT_READINESS_PLAN.md`.
- [x] Work split written: `WORK_BREAKDOWN.md` (tracks 0–3, owners, dependencies, decision queue).
- [x] Admin database upgrade page built: `staff/db-upgrade.php` (commit `39ec011`), linked from `staff/admin.php`, documented in `docs/MIGRATION.md` ("Option B").
- [x] Baseline checks: `php -l` clean on all changed PHP; `php tests/unit.php` all checks pass.

## NOT DONE
- [ ] Apply the database migration on the live InfinityFree database.

**Why it cannot be automated here:** this device cannot reach the database —
`sql105.infinityfree.com` has no A record from this network, and InfinityFree
free hosting blocks remote MySQL connections anyway. The upgrade therefore has
to be triggered from the browser by an admin.

## HOW TO FINISH (about 5 minutes, admin only)

1. **Back up first.** InfinityFree control panel → phpMyAdmin → Export → save
   the `.sql` file somewhere outside `htdocs`.
2. Open `https://indigencyportal.infinityfreeapp.com/staff/admin.php` while
   logged in as **admin**.
3. Click **Database Upgrade**.
4. Read the status table — **Missing** rows are what will be added.
5. Type `UPGRADE` in the confirmation box and submit.
6. Reload the page: every row should read **Applied**.
7. Tell me it is done — I will verify certificate QR + `track.php`, then update
   `HANDOFF.md`.

## What the page adds (only if missing)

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
