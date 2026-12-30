# Test Plan — Barangay Clearance Capstone

Run on a local/staging database with synthetic data first, never with real resident data. Record results and screenshots for the capstone documentation.

## Automated checks (local)

```bash
./tests/run.sh
```

Expected: PHP lint passes for every PHP file, Node syntax checks pass for vendored JS, and all unit checks pass (rate limiting/IP trust, office status, password policy, username validation, settings validation/watermark confirmation, CSV formula protection, clearance scope, signed verification helpers, key-field handling, and public privacy protections).

For database behavior, use a separate local/test database with synthetic records. Follow `docs/MIGRATION.md` to create it and exercise both an older schema without verification columns and a migrated schema. Never use the live database for these checks.

## Manual regression — public and staff flows

| # | Test | Steps | Expected |
|---|---|---|---|
| 1 | Public office status | Open public page over HTTPS | Status pill/banner match latest staff setting; note shown |
| 2 | Status API failure | Block `api/office-status.php` or go offline, click Refresh | Shows "Unavailable" and call-the-office note, not "Open" |
| 3 | Submit validation | Submit empty/invalid form; underage; Other without details | Client alert; server returns 422 if bypassed |
| 4 | Non-clearance blocked | Craft POST to `api/submit-request.php` with `document_type=indigency` | HTTP 422 "This portal accepts Barangay Clearance requests only."; no row created |
| 5 | Submit success | Complete valid Barangay Clearance request | Reference `CLR-YYYYMMDD-XXXXXX`, claim-stub QR shown, row `pending`, `document_type=clearance` |
| 6 | Submit rate limit | More than 8 POSTs same IP in 10 minutes | 429 "Too many requests..." |
| 7 | Login fail/lockout | Wrong password 5+ times | Generic error; then 15-minute block message |
| 8 | CSRF | POST without/with wrong token on login/dashboard/admin/settings/account | HTTP 403 "Invalid session token..." |
| 9 | Auth guard | Open dashboard/certificate/admin/logs/settings without login | Redirect to staff login |
| 10 | Claim-stub QR lookup | Scan claim QR over HTTPS with camera permission | Opens matching clearance request |
| 11 | Certificate | Open approved request certificate | `BARANGAY CLEARANCE` title/wording, logos, sample watermark, reference line, Punong Barangay name from settings |
| 12 | Certificate guard | Open certificate for pending/rejected or non-clearance id | 404 "Only approved requests can be printed." |
| 13 | Idle timeout | Wait 30+ minutes then open dashboard | Redirect login with expired message |
| 14 | XSS | Submit name/details containing `<script>` | Shown as escaped text everywhere (dashboard, tracking, certificate, logs) |
| 15 | Logout | Click Log out | Session ended; protected pages redirect to login |

## Account lifecycle checks

| # | Test | Steps | Expected |
|---|---|---|---|
| 16 | Change own password | My Account → wrong current password | Error; attempt counted; no change |
| 17 | Password policy | Try short (<10), username-equal, repeated, too-long (>72 bytes), mismatch | Rejected with specific error |
| 18 | Change own password success | Correct current + valid new + confirm | Success; old password fails; new password logs in; log `changed own password` |
| 19 | Other sessions revoked | Log in same account in two browsers; change password in one | Other browser redirected to login on next request (`?revoked=1`) |
| 20 | Add staff | Admin adds new username + temporary password | Account active `staff`; first login forces My Account password change |
| 21 | Admin reset password | Admin resets another staff password | Target session ends; old password fails; temporary password forces change; log recorded |
| 22 | Self-reset/disable blocked | Admin tries reset/disable on own row | Reset absent; disable disabled; crafted POST rejected |
| 23 | Disable/enable account | Admin disables then enables a staff account | Disabled session rejected with generic login error; enabling restores login |
| 24 | Roles and last admin | Promote staff; demote with backup admin; try demoting last active admin | Session refreshes per request; last active admin guard blocks |
| 25 | Absolute timeout | Session older than 12 hours | Redirect to login with expired message even if active |
| 26 | Login audit | View Activity Log after login/failure/logout/timeout | Events recorded; no passwords/hashes/session IDs shown |

## Tracking and remarks checks

| # | Test | Steps | Expected |
|---|---|---|---|
| 27 | Track valid | POST `track.php` with exact `CLR-...` reference + last name (any case) | Shows Barangay Clearance, status, dates, remarks; no address/birthdate/full name |
| 28 | Track wrong surname/reference | Correct reference + wrong last name; also try a non-clearance reference | Same generic "No matching request found..." |
| 29 | Track invalid format | Bad reference format / empty surname | Validation message; no lookup query exposed |
| 30 | Track rate limit | More than 10 lookups same IP in 10 minutes | Limit message; wait and retry works |
| 31 | Track headers | Inspect response | `Cache-Control: no-store`; no reference/surname in URL after POST |
| 32 | Approve with remark | Dashboard lookup pending → enter remark → Approve | Status approved; processed_by/at set; remark shown on card and tracking page; log recorded |
| 33 | Reject with remark | Enter rejection reason → Reject | Status rejected; cannot be approved later; remark shown |
| 34 | Re-decide blocked | Craft POST approve for already rejected id | No status change; no duplicate log |
| 35 | Remark length and XSS | Submit >255 characters; then remark with HTML/script | Rejected over length; stored/displayed remarks escaped |

## Settings, logs, and exports checks

| # | Test | Steps | Expected |
|---|---|---|---|
| 36 | Settings save | Admin updates barangay name/address/officials/contact and saves | Success; log `updated barangay settings`; values persist |
| 37 | Certificate uses settings | Print clearance after changing settings | Header/address/contacts/motto/officials/body reflect new values; reference printed; Punong Barangay name updates |
| 38 | Watermark guards | Fresh install print; uncheck watermark without confirm; then check confirm and disable | Fresh print shows `SAMPLE - NOT VALID`; missing confirm rejected; confirmed disable removes mark from new prints |
| 39 | Settings validation | Empty required fields; >20 council members; long names | Rejected with clear errors; nothing saved |
| 40 | Non-admin pages | Staff opens `settings.php`, `logs.php`, or `dashboard.php?export=csv` | HTTP 403 |
| 41 | Logs filters/CSV | Filter by username, action, request number, dates; export CSV | Correct subset/pagination; formula-leading cells prefixed with `'`; log entry recorded |
| 42 | Requests CSV | Admin dashboard → Export CSV with status filter | Download contains only matching clearance rows; formula-safe; log `exported requests CSV (N rows)` |
| 43 | CSV headers | Inspect export responses | `Cache-Control: no-store...`, `Content-Disposition: attachment`, `nosniff` |

## Header and security checks

| # | Check | Expected |
|---|---|---|
| 44 | `GET https://host/config/database.php` | 403/denied |
| 45 | `GET https://host/.git/config` | 403/denied |
| 46 | Response headers on public and staff pages | `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy`, HSTS on HTTPS, COOP `same-origin`, CORP `same-origin`, `X-Permitted-Cross-Domain-Policies: none` |
| 47 | `HTTP` request to production host | 301 redirect to HTTPS (except localhost) |
| 48 | Camera/scanner | Works only over HTTPS with permission; manual entry still works if denied |
| 49 | Session cookie | `HttpOnly`, `Secure` over HTTPS, `SameSite=Lax`, no JS access |

## Signed QR verification checks (local/test database)

| # | Test | Steps | Expected |
|---|---|---|---|
| 50 | Pre-migration graceful fallback | Use an older local schema with none of the five verification columns; approve and print a clearance, then open `verify.php` | Approval and printing still work without a QR; verifier shows setup pending, with no missing-column error; revocation is unavailable |
| 51 | Additive migration | On a disposable local database only, apply the exact migration from `docs/MIGRATION.md`; inspect `DESCRIBE requests` and indexes | Five verification columns and unique index exist; existing request rows remain intact |
| 52 | Signing key preservation | Save Barangay Settings after a verification key exists; submit a crafted settings POST containing `verification_hmac_key` | Other valid settings save; existing key stays unchanged; key is absent from page HTML and never accepted from form input |
| 53 | Signed QR issuance | Approve a synthetic clearance and print it with the local HTTPS/canonical URL configured | Certificate has a QR URL with a 64-hex code and HMAC signature plus a short fingerprint; reloading the same approved certificate does not rotate code/fingerprint |
| 54 | Signature and fingerprint validation | Open the QR, then alter or remove `code`/`sig`; alter a fingerprint-bound certificate field in the test DB | Correct signed link returns valid; malformed/tampered signature, unknown code, or mismatched fingerprint returns generic not-verified output |
| 55 | Public privacy | Verify a valid and a revoked synthetic clearance; inspect rendered HTML and response | Only masked first initial + surname, issue date, short fingerprint, and valid/revoked status are shown. No full name, address, birthdate, or revocation reason appears |
| 56 | Admin-only revocation | As admin, revoke an approved QR with a reason; repeat as staff; submit without CSRF token and with blank/overlong reason | Admin + valid CSRF + valid reason revokes once; staff and invalid CSRF are rejected; blank/overlong reason is rejected; reason is stored for staff but absent publicly |
| 57 | Scope and unsupported features | Try to issue/verify a non-clearance row; inspect settings and schema | Only Barangay Clearance can be issued/verified. No tombstones/purge or signature image upload is present |
| 58 | Capstone demo notice | Open the public request form, Track a Request, verify.php, and staff login/dashboard | Bilingual notice "Student capstone project. Not an official government website. Demo only: use sample data. Do not enter real personal information." is visible on each page; no "Republic of the Philippines" header on the request form and no "Official Certificate Verification" label on verify.php |

## Sign-off

- Tester: ______________________  Date: ____________  Environment: local / staging / live
- Notes/issues: ________________________________________________________________
