# Test Plan — Barangay Clearance Capstone

Run on a local/staging database with synthetic data first, never with real resident data. Record results and screenshots for the capstone documentation.

## Automated checks (local)

```bash
./tests/run.sh
```

Expected: PHP lint passes for every PHP file, Node syntax checks pass for vendored JS, and all unit checks pass (rate limiting/IP trust, office status, password policy, username validation, settings validation/watermark/HTTPS site URL, CSV formula protection, clearance scope configuration, verification code format, fingerprint determinism/tamper sensitivity, canonical QR URLs, signature filename validation).

## Manual regression — public and staff flows

| # | Test | Steps | Expected |
|---|---|---|---|
| 1 | Public office status | Open public page over HTTPS | Status pill/banner match latest staff setting; note shown |
| 2 | Status API failure | Block `api/office-status.php` or go offline, click Refresh | Shows "Unavailable" and call-the-office note, not "Open" |
| 3 | Submit validation | Submit empty/invalid form; underage; Other without details | Client alert; server returns 422 if bypassed |
| 4 | Non-clearance blocked | Craft POST to `api/submit-request.php` with `document_type=indigency` | HTTP 422 "This portal accepts Barangay Clearance requests only."; no row created |
| 5 | Submit success | Complete valid Barangay Clearance request | Reference `CLR-YYYYMMDD-XXXXXX`, QR shown, row `pending`, `document_type=clearance` |
| 6 | Submit rate limit | More than 8 POSTs same IP in 10 minutes | 429 "Too many requests..." |
| 7 | Login fail/lockout | Wrong password 5+ times | Generic error; then 15-minute block message |
| 8 | CSRF | POST without/with wrong token on login/dashboard/admin/settings/account | HTTP 403 "Invalid session token..." |
| 9 | Auth guard | Open dashboard/certificate/admin/logs/settings without login | Redirect to staff login |
| 10 | QR lookup | Scan claim QR over HTTPS with camera permission | Opens matching clearance request |
| 11 | Certificate | Open approved request certificate | `BARANGAY CLEARANCE` title/wording, logos, sample watermark, reference line |
| 12 | Certificate guard | Open certificate for pending/rejected or non-clearance id | 404 "Only approved requests can be printed." |
| 13 | Idle timeout | Wait 30+ minutes then open dashboard | Redirect login with expired message |
| 14 | XSS | Submit name/details containing `<script>` | Shown as escaped text everywhere (dashboard, tracking, certificate, verification, logs) |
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
| 37 | Certificate uses settings | Print clearance after changing settings | Header/address/contacts/motto/officials/body reflect new values; reference printed |
| 38 | Watermark guards | Fresh install print; uncheck watermark without confirm; then check confirm and disable | Fresh print shows `SAMPLE - NOT VALID`; missing confirm rejected; confirmed disable removes mark from new prints/verification |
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

## Digital certificate verification checks

| # | Test | Steps | Expected |
|---|---|---|---|
| 50 | Settings site URL | Admin saves Official site URL with `https://.../` | Saved without trailing slash; log `updated barangay settings` |
| 51 | Settings site URL validation | Try `http://...`, invalid URL, or URL containing credentials/query | Rejected with "valid https:// address"; other settings unchanged |
| 52 | Approval issues verification fields | Submit then approve a new clearance | Row has 64-char lowercase hex `verification_code`, `captain_signatory` equal to current Punong Barangay name, 64-char hex `cert_document_hash`; pending/rejected rows have none |
| 53 | Certificate QR block | Open approved clearance | Shows "DIGITALLY VERIFIED E-COPY", QR canvas, verification URL with configured `app_base_url`, short fingerprint, Punong Barangay name; loads `assets/vendor/qrcode.min.js` locally |
| 54 | Scan QR (phone) | Print/save clearance as PDF, scan QR with phone on HTTPS | Opens `https://<official-site>/verify.php?code=...` and shows "Verified Digital Copy", Barangay Clearance, reference, holder name, purpose, approval date, signatory "Punong Barangay", short + full fingerprint |
| 55 | Fingerprint match | Compare certificate short fingerprint/full URL text with verification page | Short fingerprint on page matches certificate; URL uses official domain (not request Host spoof) |
| 56 | Signatory snapshot | Approve request A as Captain A; change settings to Captain B; reload certificate A and verification page; approve request B | A still shows Captain A; B shows Captain B; codes differ |
| 57 | Generic not-found cases | Open `verify.php` with no code, malformed/short code, unknown 64-hex code, pending/rejected row code, or non-clearance row code | All show same "No matching approved certificate found." page; no personal data; uppercase paste of valid code normalizes and verifies |
| 58 | Tampered clearance | Edit/alter a saved clearance's name, purpose, date, or fingerprint and compare to verification page | Verification page still shows true record; altered copy mismatches page/fingerprint |
| 59 | Privacy on verification page | Inspect page source/response for a valid code | No address, birthdate, sex, contact numbers, or staff username; `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer`, meta robots noindex |
| 60 | Verification escaping | Submit/approve a clearance with `<script>` in name or Other purpose details; verify | Script tags escaped on certificate and `verify.php`; no alert/execution |
| 61 | Legacy approved clearance | On staging with an approved clearance row with null verification fields, open its certificate after migration | Code/signatory/hash generated and saved once; QR appears; verification page works; reopening keeps same code/fingerprint |
| 62 | Signature upload | Admin uploads valid PNG/JPG/WebP (≤512 KB), then approves a new clearance | Stored as `staff/signatures/captain-<16 hex>.<ext>`; preview appears; newly approved clearance shows signature above captain name; `.htaccess` present; already-issued clearances unchanged |
| 63 | Invalid signature upload | Upload `.php`/fake image/oversized file | Rejected with clear error; settings unchanged; no file added under `staff/signatures/`; existing signature preserved |
| 64 | Remove/replace signature | Check remove or upload replacement, save | Setting updated; referenced old files remain and old clearances keep original signature; unreferenced old file deleted; new approvals use new setting or no signature |
| 65 | Verification rate limit | Request `verify.php` more than 60 times from one IP in 10 minutes | After limit, HTTP 429 "Too many verification attempts"; wait 10 minutes and retry works |
| 66 | Watermark on verification | With watermark enabled, verify approved clearance; then disable with confirmation and re-verify | Enabled: "SAMPLE - NOT VALID" notice on verification page and certificate mark present. Disabled: both absent |
| 67 | Old-schema tolerance (staging) | Run code before applying verification columns: submit/approve/open certificate/verify/save settings | Certificate renders without QR block; `verify.php` returns generic not-found; approval still works; no fatal errors; apply migration for full verification |
| 68 | Signature preservation on deploy | Upload signature on server, run deploy dry-run/upload or File Manager update with clean zip | `staff/signatures/` and signature file remain; local uploads not pushed by `deploy.sh` |

## Sign-off

- Tester: ______________________  Date: ____________  Environment: local / staging / live
- Notes/issues: ________________________________________________________________
