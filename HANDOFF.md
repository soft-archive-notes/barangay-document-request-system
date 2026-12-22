# Handoff
Project: Barangay Document Request System
## Read first
- Work log is `~/LOG.md` (outside the repo); no `.log` files exist in this repo.
- Only shell file is `tests/run.sh`. No `password_rotation.sh` or any `*rotation*` file exists in the repo.
## Current task
- Check website error + review recent updates — DONE (fixes applied, not committed/deployed).
- Compare barangay clearance with the main features and list what's missing — DONE.
- Solidify the plan before changing code — DONE.
- Rotate MySQL password + FTP-deploy config/database.php — DONE (see Rotation log below).
- Implement Editable Certificate feature — DONE (see Changes below).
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
- Did NOT run or deploy any migration (schema.sql + MIGRATION.md only; migration must be applied manually before using the edit feature on existing installs).
- Did not change existing secrets; old unedited certificates are unaffected.
## Plan
1. Stay on `kilo-work` (already there).
2. Apply the `certificate_edits` migration (docs/MIGRATION.md) on staging before production use — do NOT run/deploy without telling me first.
3. Re-run baseline checks after any further change.
4. Update this file before stopping.
## Rules
- Work only on the kilo-work branch
- No passwords, keys or resident data in files
- Update this file before stopping
