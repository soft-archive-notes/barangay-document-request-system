# Test Plan — Account Lifecycle, Tracking, Settings, Exports, and Certificate Verification

Run on a local/staging database with synthetic data first, never with real resident data. Record results and screenshots in the session log.

## Automated checks (local)

```bash
./tests/run.sh
```

Expected: PHP lint passes for every PHP file, Node syntax checks pass for vendored JS, and all unit checks pass (rate limiting/IP trust, office status, password policy, username validation, settings validation/watermark/HTTPS site URL, CSV formula protection, verification code format, fingerprint determinism/tamper sensitivity, canonical QR URLs, signature filename validation, profile export/import validation/secrets exclusion, backup escaping/reminder helpers, release-log date bounds, certificate logo cache-busting).

## Manual regression — existing flows

| # | Test | Steps | Expected |
|---|---|---|---|
| 1 | Public office status | Open public page over HTTPS | Status pill/banner match latest staff setting; note shown |
| 2 | Status API failure | Block `api/office-status.php` or go offline, click Refresh | Shows "Unavailable" and call-the-office note, not "Open" |
| 3 | Submit validation | Submit empty/invalid form; underage; business without details; Other without details | Client alert; server returns 422 if bypassed |
| 4 | Submit success | Complete valid request | Reference `IND-YYYYMMDD-XXXXXX`, QR shown, row `pending` in DB |
| 5 | Submit rate limit | More than 8 POSTs same IP in 10 minutes | 429 "Too many requests..." |
| 6 | Login fail/lockout | Wrong password 5+ times | Generic error; then 15-minute block message |
| 7 | CSRF | POST without/with wrong token on login/dashboard/admin/settings/account | HTTP 403 "Invalid session token..." |
| 8 | Auth guard | Open dashboard/certificate/admin/logs/settings without login | Redirect to staff login |
| 9 | QR lookup | Scan claim QR over HTTPS with camera permission | Opens matching request |
| 10 | Certificate | Open approved request certificate | Correct title/wording, logos, sample watermark, reference line |
| 11 | Certificate guard | Open certificate for pending/rejected id | 404 "Only approved requests can be printed." |
| 12 | Idle timeout | Wait 30+ minutes then open dashboard | Redirect login with expired message |
| 13 | XSS | Submit name/remarks containing `<script>` | Shown as escaped text everywhere (dashboard, tracking, certificate, logs) |
| 14 | Logout | Click Log out | Session ended; protected pages redirect to login |

## New checks — account lifecycle

| # | Test | Steps | Expected |
|---|---|---|---|
| 15 | Change own password | My Account → wrong current password | Error; attempt counted; no change |
| 16 | Password policy | Try short (<10), username-equal, repeated, too-long (>72 bytes), mismatch | Rejected with specific error |
| 17 | Change own password success | Correct current + valid new + confirm | Success message; old password fails; new password logs in; log `changed own password` |
| 18 | Other sessions revoked | Log in same account in two browsers; change password in one | Other browser is redirected to login on next request (`?revoked=1`) |
| 19 | Add staff | Admin adds new username + temporary password | Account appears active `staff`; first login redirects to My Account?force=1; change required before dashboard |
| 20 | Admin reset password | Admin resets another staff password | Success; target's existing session ends; old password fails; temp password logs in and forces change; log `reset password for ...` |
| 21 | Self-reset blocked | Admin tries reset/disable on own row | Reset button absent; disable disabled; crafted POST rejected with message |
| 22 | Disable account | Admin disables a staff account | Target session ends on next request; login rejected with generic error; log `disabled staff ...` |
| 23 | Enable account | Admin enables the account | Login works again; log `enabled staff ...` |
| 24 | Role promote | Admin promotes staff to admin | Target's existing session ends; next login has admin menu/access; log `changed role ... to admin` |
| 25 | Last admin guard | With only one active admin, attempt to demote/disable | Rejected "At least one active admin account must remain." |
| 26 | Self-demotion with backup admin | With two active admins, admin demotes self | Redirects to dashboard as staff; admin pages return 403; role refreshed |
| 27 | Absolute timeout | Session older than 12 hours | Redirect to login with expired message even if active |
| 28 | Login audit | View Activity Log after login/failure/logout/timeout | Events recorded; no passwords/hashes/session IDs shown |

## New checks — tracking and remarks

| # | Test | Steps | Expected |
|---|---|---|---|
| 29 | Track valid | POST `track.php` with exact reference + last name (any case) | Shows document type, status, dates, remarks; no address/birthdate/full name |
| 30 | Track wrong surname | Correct reference + wrong last name | Same generic "No matching request found..." as wrong reference |
| 31 | Track invalid format | Bad reference format / empty surname | Validation message; no lookup query exposed |
| 32 | Track rate limit | More than 10 lookups same IP in 10 minutes | Limit message; wait and retry works |
| 33 | Track headers | Inspect response | `Cache-Control: no-store`; no reference/surname in URL after POST (form posts to `track.php`) |
| 34 | Approve with remark | Dashboard lookup pending → enter remark → Approve | Status approved; processed_by/at set; remark shown on card and tracking page; log `approved` + ref |
| 35 | Reject with remark | Enter rejection reason → Reject | Status rejected; remark shown on card/tracking; cannot be approved later |
| 36 | Re-decide blocked | Craft POST approve for already rejected id | No status change; no duplicate log |
| 37 | Remark length | Submit >255 characters | Rejected with error; status unchanged |
| 38 | Remarks XSS | Remark contains HTML/script | Escaped on dashboard and tracking |

## New checks — settings and certificates

| # | Test | Steps | Expected |
|---|---|---|---|
| 39 | Settings save | Admin updates barangay name/address/officials/contact and saves | Success; log `updated barangay settings`; values persist after reload |
| 40 | Certificate uses settings | Print certificate after changing settings | Header/address/contacts/motto/officials/body place reflect new values; reference printed |
| 41 | Watermark default | Fresh install, print certificate | `SAMPLE - NOT VALID` visible |
| 42 | Watermark guard | Uncheck watermark without confirmation checkbox | Validation error; watermark remains enabled |
| 43 | Watermark disable | Check watermark off + confirm checkbox, save, print | Watermark absent; log recorded; re-enable when testing/demo |
| 44 | Settings validation | Empty required fields; >20 council members; long names | Rejected with clear errors; nothing saved |
| 45 | Non-admin settings/logs | Staff opens `settings.php` or `logs.php` | HTTP 403 "Admins only." |

## New checks — logs and CSV exports

| # | Test | Steps | Expected |
|---|---|---|---|
| 46 | Logs filters | Filter by username, action text, request number, from/to dates | Correct subset; pagination count/page preserved |
| 47 | Logs clear filters | Click Clear filters | Returns to unfiltered first page |
| 48 | Logs CSV | Export filtered CSV | File downloads; headers correct; rows match filters; formula-leading cells prefixed with `'`; log entry `exported activity log (N rows)` |
| 49 | Requests CSV | Admin dashboard → Export CSV with status/type filter | File downloads with matching requests; all relevant columns; formula-safe cells; log `exported requests CSV (N rows)` |
| 50 | CSV access control | Staff tries `dashboard.php?export=csv` | HTTP 403 "Admins only." |
| 51 | CSV no-store | Inspect export response headers | `Cache-Control: no-store...`, `Content-Disposition: attachment`, `nosniff` |

## Security/header checks

| # | Check | Expected |
|---|---|---|
| 52 | `GET https://host/config/database.php` | 403/denied |
| 53 | `GET https://host/.git/config` | 403/denied |
| 54 | Response headers on public and staff pages | `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy`, HSTS on HTTPS, COOP `same-origin`, CORP `same-origin`, `X-Permitted-Cross-Domain-Policies: none` |
| 55 | `HTTP` request to production host | 301 redirect to HTTPS (except localhost) |
| 56 | Camera/scanner | Works only over HTTPS with permission; manual entry still works if denied |
| 57 | Session cookie | `HttpOnly`, `Secure` over HTTPS, `SameSite=Lax`, no JS access |

## New checks — digital certificate verification

| # | Test | Steps | Expected |
|---|---|---|---|
| 58 | Settings site URL | Admin saves Official site URL with `https://.../` | Saved without trailing slash; log `updated barangay settings` |
| 59 | Settings site URL validation | Try `http://...`, invalid URL, or URL containing credentials/query | Rejected with "valid https:// address"; other settings unchanged |
| 60 | Approval issues verification fields | Submit a new request; approve in dashboard | Row has 64-char lowercase hex `verification_code`, `captain_signatory` equal to current Punong Barangay name, 64-char hex `cert_document_hash`; pending/rejected rows have none |
| 61 | Certificate QR block | Open approved certificate | Shows "DIGITALLY VERIFIED E-COPY", QR canvas, verification URL with configured `app_base_url`, short fingerprint, Punong Barangay name; `assets/vendor/qrcode.min.js` loaded locally |
| 62 | Scan QR (phone) | Print/save certificate as PDF, scan QR with phone on HTTPS | Opens `https://<official-site>/verify.php?code=...&sig=...` (newer codes) and shows "Valid certificate", approved title, masked holder name (e.g. `J. Dela Cruz`), date issued, valid-until (or "No expiry"), and short fingerprint; no reference, purpose, full name, or signatory |
| 63 | Fingerprint match | Compare certificate short fingerprint with verification page | Short fingerprint on page matches certificate when valid; full URL uses official domain (not request Host spoof); tampering with `sig` yields generic Not verified page |
| 64 | Signatory snapshot | Approve request A as Captain A; change settings to Captain B; reload certificate A and verification page; approve request B | A still shows Captain A; B shows Captain B; codes differ |
| 65 | Generic not-found cases | Open `verify.php` with no code, malformed/short code, unknown 64-hex code, or code of a pending/rejected request (none issued) | All show the same "No matching approved certificate found." page; no reference/name/personal data; no indication whether a record exists. Uppercase paste of a valid code is normalized and still verifies. |
| 66 | Tampered certificate | Edit/alter a saved certificate's name, purpose, date, or fingerprint and compare to verification page | Verification page still shows the true record; altered data does not match the page/fingerprint; holder/employer should reject mismatch |
| 67 | Privacy on verification page | Inspect page source/response for a valid code | No full name, reference, purpose, address, birthdate, sex, contact numbers, signatory, or staff username; masked name only; `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, meta robots noindex |
| 68 | Verification escaping | Submit/approve request with `<script>` in name/purpose; verify | Script tags are escaped on certificate and `verify.php`; no alert/execution |
| 69 | Other document types | Approve and verify a non-clearance document from the full system | Verification page shows its matching title (e.g., Certificate of Indigency); pending/rejected never verify |
| 70 | Legacy approved rows | On staging with an approved row that has null verification fields, open its certificate after migration | Verification code/signatory/hash are generated and saved once; certificate shows QR; verification page works; re-opening keeps the same code/fingerprint |
| 71 | Signature upload | Admin uploads valid PNG/JPG/WebP (≤512 KB) in settings, then approves a new request | Stored as `staff/signatures/captain-<16 hex>.<ext>`; preview appears; newly approved certificate shows signature above captain name; `.htaccess` present in folder; already-issued certificates do not change |
| 72 | Invalid signature upload | Upload `.php`/fake image/oversized file | Rejected with clear error; settings unchanged; no file added under `staff/signatures/`; existing signature preserved |
| 73 | Remove/replace signature | Check remove or upload replacement, save | Setting updated; if any issued certificate references the old image it remains on disk and old certificates keep showing it; if unreferenced, old file is deleted; newly approved certificates use the new setting or show no signature |
| 74 | Verification rate limit | Request `verify.php` more than 60 times from one IP in 10 minutes | After limit, HTTP 429 page "Too many verification attempts"; wait 10 minutes and retry works |
| 75 | Watermark on verification | With watermark enabled, verify an approved request; then disable with confirmation and re-verify | Enabled: "SAMPLE - NOT VALID" notice appears on verification page and certificate mark present. Disabled: both absent |
| 76 | Old-schema tolerance (staging) | Run new code before applying new migration columns: submit/approve/open certificate/verify/save settings | Certificate renders without QR block; `verify.php` returns generic not-found; approval still works; no fatal errors; apply migration afterward for full verification |
| 77 | Signature preservation on deploy | Upload signature on server, then run FTP dry-run/deploy or File Manager overwrite with clean zip | `staff/signatures/` and signature file remain; local uploads are not pushed by `deploy.sh` |

## Group B checks — audit chain, retention, minimal QR (apply migration first)

| # | Test | Steps | Expected |
|---|---|---|---|
| 78 | Audit chain starts | After migration, perform a staff action (e.g., open certificate/logout) then open Activity Log | Chain shows intact; hashed row count includes new action; head hash displayed; legacy rows shown as prefix; new row has non-empty `prev_hash`/`entry_hash` |
| 79 | Audit tamper detection | On staging, change one character of a hashed log row's `action` or delete a middle row directly in DB; reload Activity Log | Chain shows BROKEN with broken row id/reason; restore DB afterward |
| 80 | Audit head digest | Click "Download current head digest" | Downloads text file with chain_ok=yes, head_id/head_hash matching page, counts, anchor fields; action logged |
| 81 | Request source | Submit one request online and one via staff "+ New walk-in request" | New rows have `source` = `online` and `walk_in`; old rows default `online` |
| 82 | QR expiry | Set QR validity days to 1 in settings; approve/edit a request to issue a code; set its `verification_expires_at` to yesterday on staging DB (or test helper) and open verify page | Verify page shows Expired with bilingual guidance; audit/print still works |
| 83 | QR revocation | As admin, open an approved request, enter revoke reason, revoke QR; verify page; retry revoke | Verify shows Revoked; second revoke rejected as already revoked; activity log records revocation; non-admin cannot revoke |
| 84 | Replaced QR | Edit an approved certificate to force a new code; open old QR and new QR | Old QR shows Replaced / Outdated; new QR shows Valid; short fingerprint hidden on replaced page |
| 85 | Retention preview/purge | Set retention windows on staging with old test rows and backup; open Data Retention; type wrong confirmation, then PURGE | Preview shows counts/cutoffs; wrong confirmation refuses; PURGE deletes in chunks and logs; verified request purge leaves tombstone; old QR shows correct status from tombstone; chain remains intact using anchor |
| 86 | Retention safety guard | On a schema without `verification_tombstones`, attempt to purge verified requests | Blocked with message to run Database Upgrade first; no verified request deleted |
| 87 | Settings key preservation | Save Barangay Settings after QR signing key exists | QR signing key preserved (not rotated/displayed); previously printed signed QR links still verify; manually posting a `verification_hmac_key` field does not change key |

## Sign-off

- Tester: ______________________  Date: ____________  Environment: local / staging / live
- Notes/issues: ________________________________________________________________

## S4 report checks — monthly analytics + treasurer CSV (Group B migration recommended)

| # | Test | Steps | Expected |
|---|---|---|---|
| 88 | Reports access control | Log in as staff (non-admin) and open `staff/reports.php`; log in as admin and open Staff accounts → Monthly Report | Non-admin gets 403; admin sees month picker, KPI cards, source/document/equity sections, print button, and CSV links |
| 89 | Report totals match SQL | Pick a month with known requests; compare total/approved/rejected/pending, source split, document breakdown, and average turnaround with manual SQL on `requests.created_at` in that month | Numbers match; old rows before `source` column count as Online |
| 90 | Small-cell suppression | Pick/create a month where a source or document type has 1–4 requests | That cell shows "Fewer than 5 (suppressed)" and its share shows "—"; counts ≥5 display normally |
| 91 | Printable report | Click Print / Save as PDF, preview A4 | Barangay header, month, prepared-by line, KPI cards, tables print cleanly; toolbar/buttons/export box hidden; no raw resident names or birthdates on the page |
| 92 | Summary + detail CSV | Download monthly summary CSV and detail CSV | Summary has aggregate rows only; detail has raw request rows and asks for confirmation; both are admin-only, formula-safe, logged in Activity Log |
| 93 | Treasurer CSV | Choose a date range and download treasurer CSV | One row per request in range with stable fee/exempt/OR columns (blank until fees/OR fields exist); invalid/reversed/>366-day range returns 400; action logged |
| 94 | Pre-migration tolerance | On an old schema without `requests.source` (staging), open reports | Page still loads, shows notice that source tracking needs the upgrade, and counts all requests as Online |

## Certificate fixes + live regression checks (2026-12-23)

| # | Test | Steps | Expected |
|---|---|---|---|
| 95 | Long verification URL QR | Open/print an approved certificate whose signed verify URL is ~190+ chars | QR canvas renders at 600x600 using `CorrectLevel.L` (no "code length overflow"), displayed in a `1.55in` white box with `.10in` quiet-zone padding; QR text includes the official verification host; scanning/opening its URL reaches verify.php with Valid/appropriate status; the whole verification footer stays inside one 8.5x13in sheet even on the longer Indigency template (content auto-scales slightly if needed) |
| 96 | Certificate address dedupe | Use an address that already contains barangay/city (e.g., `Purok 1, Barangay Sample, Sample City`) and a short address (e.g., `testing`); open certificate | Full address prints once; short address gets `, Barangay Sample, Sample City` appended |
| 97 | Logo images/label/cache-bust | Ensure valid PNGs exist at `staff/seal.png` and `staff/bagong.png`; open certificate; replace one image via Profile & Branding and reopen | Both render as images (HTTP 200 PNG), no `.logo.empty` placeholders; secondary caption says `Logo`; image `src` includes `?v=<mtime>-<hash>` and changes after replacement so cached broken images are bypassed |
| 98 | Manila timestamp sync | After a new assisted/approve/edit/revoke/logout action, compare activity log, QR revoke timestamp, and dashboard with current Asia/Manila time | Timestamps match current Manila time (no +390s host clock skew) |
| 99 | Atomic edit save | As admin, save an approved certificate edit with a reason | POST returns 302 `edit-certificate.php?id=...&saved=1` (empty body), signed-in landing page shows saved message; edit history + log + rotated QR committed together; old QR shows Replaced / Outdated; no partial-write error |
| 100 | Temp-data cleanup | After live regression with temporary requests | Temp request rows, edit history, and tombstones removed; audit hash chain intact; user data untouched |

## S6 white-label, backup & daily release log checks (2026-12-23)

| # | Test | Steps | Expected |
|---|---|---|---|
| 101 | Profile export | As admin open Profile & Branding, click Download profile JSON; inspect response | `application/json` with `Cache-Control: no-store`; envelope `format=barangay-portal-profile`, `version=1`, `generated_at`, `settings`; includes public barangay/official/processing/retention/watermark settings; excludes `verification_hmac_key`, `audit_chain_anchor`, `captain_signature_file`, `last_backup_at`, staff, requests, logs, and resident data; action logged |
| 102 | Profile access control | Non-admin opens `staff/profile.php`, exports/imports | HTTP 403 "Admins only."; no profile downloaded or changed |
| 103 | Profile import | Import exported profile into a fresh/staging install; try invalid JSON, wrong format, unsupported version, >100 KB, invalid field values | Valid import replaces public settings and keeps target signing key, audit anchor, signature file, backup timestamp, staff, requests, logs, images; log `imported barangay profile`; invalid files show clear errors and change nothing |
| 104 | Branding uploads | Upload valid PNG seal/logo; try non-PNG/JPG renamed PNG, oversized >1 MB, <10 px, >3000 px, non-admin | Valid uploads replace `staff/seal.png` / `staff/bagong.png`, log action, certificate URL version changes; invalid uploads rejected and current image unchanged; non-admin 403 |
| 105 | Backup download | As admin open Backup & Continuity, download backup; inspect headers/body and server `htdocs`; try non-admin/CSRF-invalid POST | Admin gets timestamped `.sql.gz` (or `.sql`) with `no-store`, containing `SHOW CREATE TABLE` + data for all tables; no backup file left under `htdocs`; action logged; `last_backup_at` updated; non-admin 403; bad CSRF 403 |
| 106 | Backup reminder | Set `last_backup_at` to empty, then 3 days ago, then 8 days ago on staging; reload Backup & Continuity | No timestamp => warning "No backup recorded yet"; 3 days => no warning, shows `3 days ago`; 8 days => overdue warning shown; downloading refreshes timestamp to today |
| 107 | Restore drill | Download backup, `gzip -t` if gz, import into a fresh empty test database, point a test copy at it | All tables import without errors; counts for requests/staff/logs/settings match source; test login, dashboard, certificate + QR verify, logs, reports, release log, settings all work; no secrets/backup committed or left in web root |
| 108 | Release log access/date | Open `staff/release-log.php` as staff and as admin; navigate previous/next/today/date picker; use invalid `date=2026-02-30` | Both authenticated roles can open; unauthenticated redirects to login; defaults to Asia/Manila today; invalid date falls back to today; page view logged in Activity Log |
| 109 | Release log contents | On staging, have approved requests processed on two dates plus pending/rejected rows; open one date | Shows only `status=approved` rows whose effective processed/released time is in that Manila day, ordered by time; reference, resident name, document title, time, processed/released by; count matches rows; pending/rejected/other-date rows absent; fee/OR columns hidden when schema lacks them and shown when fee columns exist |
| 110 | Release log print | Click Print / Save as PDF for a typical day's log | A4 portrait: barangay header/address, "DAILY RELEASE LOG", weekday/date/generated-by, table with borders, Prepared by (Barangay Staff) and Verified by (Barangay Treasurer) signature lines, privacy note; toolbar/date controls hidden; typical day fits on one page; no raw data exported elsewhere |
| 111 | Edit certificate preview polish | Open `staff/edit-certificate.php?id=<approved>` and click Preview | Preview uses certificate sheet styles (header/logos/aside/body/verify block) and renders the QR at 600x600 with `CorrectLevel.L`; logos use cache-busted URLs; no unstyled plain text or blank QR |
| 112 | S6 secret/hygiene check | Verify repo and live `htdocs` after deploy | No `config/database.php`, `*.sql`, `*.zip`, `*.log`, `staff/signatures/*`, profile exports, or backups in Git/public web root; changed live files match local sizes; `config/database.php` remains present on server only |

## S5 fees, exemptions, OR & release checks (apply fees/OR migration first)

| # | Test | Steps | Expected |
|---|---|---|---|
| 113 | Fee settings save | As admin open Barangay Settings → Fees, Exemptions & OR; set custom fee labels/amounts, tick Free for one document, edit exemption reasons (`CODE | English | Filipino`), save | Success; values persist after reload; Free document stores amount `0.00`; log `updated barangay settings`; profile export includes the fee keys and no secret keys |
| 114 | Fee settings validation | Try negative/`abc`/3-decimal/over-99999.99 fee, blank/overlong label, malformed exemption line, duplicate code, bad code characters | Rejected with clear field-specific errors; nothing saved; valid other fields unchanged on reload |
| 115 | Public fee display | Reload public form in English, Filipino, and bilingual | Fees & exemptions card lists each document fee/free state; document choice cards show fee line; exemption list is translated; no online-payment wording or controls; no hard-coded legal policy |
| 116 | Approval auto-fill + fee | Submit a request, open dashboard pending card | Fee auto-filled from Barangay Settings; OR optional; approve with fee amount and OR | Approved card shows fee/OR; request row stores fee amount/exemption/OR; OR remains optional; audit log approval includes fee summary |
| 117 | Exemption / waived flow | Approve another request; pick an exemption reason (checkbox auto-checks), confirm fee field | Stored `fee_exempt=1`, `exemption_code` set, `fee_amount=0.00`; dashboard/claim stub/Track/release log/reports show waived (PHP 0.00) with code; no OR required; blank exemption code or unknown code rejected |
| 118 | Duplicate OR warning | Approve/update two requests with the same OR number (e.g. one OR covering two documents) | Both save successfully (not blocked); each dashboard card shows "Duplicate OR warning" naming the other reference; log records OR values; changing OR updates warning |
| 119 | Release flow | On approved card open Release / fee & OR; tick "Mark as released now" and save; reopen card | `released_at`/`released_by` stored; card shows release time + username; release log places row on release Manila day; audit log `updated fee/OR/release: ... released`; existing released request cannot be re-marked accidentally and shows release note |
| 120 | Edit fee/OR after approval | Update fee amount, switch between exempt and non-exempt, clear OR, save | Changes persist; moving to exempt stores `0.00` + code and clears non-exempt amount; switching back clears exemption code; duplicate warning recalculates; audit log records change (only when values changed) |
| 121 | Claim stub + Track | Open printable claim stub and Track Request for pending, approved, exempt, released rows | Fee line shows assessed/waived/free with bilingual wording; OR shown when present; released timestamp/user shown when present; rejected rows hide fee; no address/birthdate exposed on Track |
| 122 | Public print stub | Submit a request online and use success-screen Print claim stub | Stub shows fee from current schedule as assessed on approval, bilingual, with exemption note; no resident data leaked beyond existing stub fields; QR/track URL intact |
| 123 | Release log fee columns | Open Daily Release Log for a day with paid, exempt, free, and legacy rows | Fee column shows `PHP 75.50`, `Waived (PHP 0.00) — CODE`, `PHP 0.00`, or `—` as appropriate; OR column shows value or `—`; release time/by use `released_at`/`released_by` when present else processed fields |
| 124 | Reports fee summary | Open Monthly Report for a month with paid + exempt + OR rows | Fees & OR summary shows exempt count, total fees assessed excluding waived, and requests with OR; small-cell suppression still applies; no raw names |
| 125 | Treasurer CSV | Download treasurer CSV for a date range covering paid/exempt rows; try reversed, invalid, >366-day range | CSV has one row per request with fee/exempt/code/OR/released columns; exempt rows have 0 amount and Yes; formula-leading cells neutralized; confirm warning shown; invalid range 400; action logged |
| 126 | Old-schema tolerance (staging) | Run new code before fees/OR migration columns exist: open dashboard, settings, release log, reports, Track, claim stub, public form | Pages load without fatal errors; fee/OR controls on dashboard show upgrade notice; release log hides fee/OR columns with note; public fees still render from defaults/settings; approve still works; apply migration afterward to enable S5 |

## 2026-12-25 cache/versioning + hardening + holiday checks

| # | Test | Steps | Expected |
|---|---|---|---|
| 127 | HTML cache revalidation | Request `/`, `/index.html`, `/track.php`, `/privacy.php`, `/api/office-status.php` over HTTPS | `Cache-Control` includes `no-store, no-cache, must-revalidate, max-age=0`; `Pragma: no-cache` where set; no 30-day `max-age=2592000` on HTML/PHP |
| 128 | Asset cache + versions | Request `/assets/portal.css?v=20261225`, `/assets/portal.js?v=20261225`, `/assets/vendor/qrcode.min.js?v=20261225`, `/assets/vendor/html5-qrcode.min.js?v=20261225`; inspect page source | Static assets send `Cache-Control: public, max-age=604800`; homepage, Track, flyer, claim stub, and dashboard reference versioned URLs (200 OK) |
| 129 | Track noindex | Request `/track.php` and inspect headers/source | `X-Robots-Tag: noindex, nofollow` header and `<meta name="robots" content="noindex, nofollow">` present |
| 130 | Staff auth direct access | Request `/staff/auth.php` unauthenticated | HTTP 404 ("Not found."), not an empty 200; staff pages that include it still redirect to login normally |
| 131 | Favicon | Request `/favicon.ico` and open homepage | HTTP 200 `image/x-icon` (or image type); homepage has `<link rel="icon" href="favicon.ico">`; generic placeholder icon, not an official seal |
| 132 | Stale live docs synced | Compare live `/assets/vendor/README.md` and `/config/database.example.php` with repo | Live files match repo: vendor README shows patched qrcode SHA-256 `69b1d386...`; database example documents both `SET time_zone` and `SET timestamp = time()`; live `config/database.php` untouched |
| 133 | Internal `.kilo` blocked | Request `/.kilo/kilo.jsonc` | 403/404 (denied by `.htaccess` while live file deletion awaits explicit approval); no repo `.kilo` deletion performed |
| 134 | Holiday defaults | Open Barangay Settings → Holiday closures; inspect list | 21 dates: 2026-12-25, 2026-12-30, 2026-12-31 plus all 2027 regular holidays and special (non-working) days from Proclamation No. 1427; EDSA 2027-02-25 excluded (special working day); note explains Eid dates are added when proclaimed and list stays editable |
| 135 | Office status holiday notes | As admin set status Closed with note `Closed – Christmas Day.` on 2026-12-25; set `Closed – Weekend.` on 2026-12-26 | Public `/api/office-status.php` and homepage pill show Closed with exact note and fresh `updated_at`; dashboard shows updated by staff actor; logged |
| 136 | Target release skips holidays | Unit check or staging request created 2026-12-29 with 1 working day; and 2027-12-23 with 1 working day | Target release is 2027-01-04 and 2027-12-27 respectively (skips Dec 30/31/Jan 1 and Christmas Eve/Day/weekend) |
| 137 | Demo placeholders remain clearly marked | Check public index, flyer, privacy, track, verify, staff login, and certificate watermark | Demo notice ("Demo only: use sample data. Do not enter real personal information.") visible; certificate shows `SAMPLE - NOT VALID`; no invented official names, contacts, or seal |

## 2026-12-26 minor applicants (15–17) with guardian consent

| # | Test | Steps | Expected |
|---|---|---|---|
| 138 | Age matrix | On the public form pick each document and purpose, enter a birthdate for age 14, 15, 16, 17, and 18 | 14 rejected for all; 15–17 accepted for Indigency, Residency, Good Moral, Jobseeker, and Clearance only with purpose `Employment`; 15–17 rejected for Clearance other purposes, Business, and Cedula; age hint updates immediately and matches server rules; portal-info returns `min_ages` and `clearance_employment_min_age` |
| 139 | Guardian fields required for minors | As an eligible 15–17 applicant, submit with each guardian field missing in turn and with consent unchecked | Client blocks first with field-specific bilingual error; bypassing client (direct POST) server returns 422 with matching `errors` keys for guardian name, relationship, contact, and consent; no row is created |
| 140 | Guardian consent wording | Inspect public guardian section and claim stub/forms | Exact English/Filipino wording appears: "I am the parent/guardian of the applicant and I consent to this request and the use of the information given for processing it." / "Ako ang magulang/tagapag-alaga ng aplikante at pumapayag ako sa kahilingang ito at sa paggamit ng impormasyon para maproseso ito."; note says staff confirm consent in person and a checkbox alone does not prove consent |
| 141 | Minor submission persists | Submit an eligible 15–17 request online with guardian data, then inspect DB/staff views | Row stores guardian name/relationship/contact and non-null `guardian_consent_at`; dashboard card and claim stub show Parent/Guardian details; public Track and Verify pages do not show guardian data |
| 142 | Adult request unaffected | Submit a request with an 18+ birthdate while sending stray guardian fields | Accepted without guardian requirement; stored guardian fields are empty and `guardian_consent_at` is NULL |
| 143 | Staff walk-in minor flow | As staff open New walk-in request; enter an eligible 15–17 applicant with guardian data and consent; retry with a missing field | Hint explains the age rules; saved row records `source=walk_in` plus guardian data/consent timestamp; error state keeps entered guardian values and shows messages; consent confirm note shown |
| 144 | Pre-migration minor fail-safe | On a schema without guardian columns (staging), submit an adult request and an eligible minor request | Adult request saves normally; minor request returns a generic error and no row is written (no silent drop of guardian/consent data); upgrade page lists the 4 guardian columns |
| 145 | Guardian columns migration | Run Database Upgrade on a schema lacking guardian fields; verify `SHOW COLUMNS FROM requests LIKE 'guardian_%'` | Adds `guardian_name`, `guardian_relationship`, `guardian_contact`, `guardian_consent_at` with existing rows defaulting empty/NULL; rerun reports nothing to do |
| 146 | Certificate age output | Open/print approved certificates for a minor and an adult (Indigency and Residency included) | Body prints actual age and "born on <birthdate>" (no "of legal age" wording for records with birthdate); no parent/guardian line appears on the certificate; jobseeker undertaking remains separate |
| 147 | Admin CSV guardian columns | Export dashboard request CSV on upgraded schema | Includes `guardian_name`, `guardian_relationship`, `guardian_contact`, `guardian_consent_at` columns; blank for adults; formula-safe as before; non-admin cannot export |
| 148 | Unit coverage | Run `php tests/unit.php` and `git diff --check` | All checks pass (currently 203), including age matrix, clearance Employment exception, guardian validation/consent, adult clearing, certificate actual age/no guardian line, portal-info and upgrade schema checks |
