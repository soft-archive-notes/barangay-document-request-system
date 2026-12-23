# Capstone UI Audit — Phase 1

Scope: public-facing text/markup and tracked files that could look deceptive or conflict with "Fake data only. No real seal or officials' names." No resident data, passwords, or keys are included in this report.

## Changes made (Kilo commit `c6f973a`, reviewed by OpenCode)

Public capstone notice updated to include the explicit warning on:

- `index.html:234` (bilingual EN/FIL)
- `track.php:221` (bilingual EN/FIL)
- `verify.php:241`
- `staff/login.php:78`
- `privacy.php:51` (new visible notice box near the top, plus matching CSS)
- `privacy.php:59` (section 1 "Who we are" repeats the warning)
- `flyer.php:110`

Standard wording:

> Student capstone project. Not an official government website. Demo only: use sample data. Do not enter real personal information.

Filipino counterpart on bilingual pages:

> Proyekto ng estudyante. Hindi ito opisyal na website ng gobyerno. Demo lamang: gumamit ng sample data. Huwag maglagay ng tunay na personal na impormasyon.

No inline JavaScript was changed.

## Phase 1 data/default cleanup (approved by User/Rico, applied 2026-12-23)

- Live DB was backed up first (full SQL dump stored outside the repo with mode 600). Live DB settings and all 19 requests were then replaced with demo data; old `certificate_edits` (4 rows) and `rate_limits` (27 rows) were cleared. Activity log hash chain, staff accounts, and office status were left untouched.
- Default/live identity now: `Barangay Sample`, `Sample City`, `Barangay Sample, Sample City 0000, Philippines`, dummy contact numbers `000 - 000 - 0000; 000 - 000 - 0001`, slogan `Serbisyo Para sa Lahat`, and `Sample Punong Barangay`.
- Fallback strings in `config/settings.php`, `config/certificate_render.php`, `staff/certificate.php`, and `flyer.php` now use the same sample identity.
- Privacy contact in `privacy.php` is now `Capstone Project Team` / `coding1234.e@gmail.com`.
- `app_base_url` now defaults to and is stored as `https://indigencyportal.infinityfreeapp.com`.
- 19 fake requests were inserted (18 approved, 1 pending; 17 online, 2 walk-in; all seven document types represented). Fake names use surname `Sample`; reference numbers follow `IND-202612DD-SMPLXX` (e.g. `IND-20261201-SMPL01` + last name `Sample`).

## Audit findings and status

| # | File:line | Finding | Severity | Status / action |
|---|-----------|---------|----------|-----------------|
| 1 | `config/settings.php:10-14` | Real-sounding default barangay identity and contact details. | high | **Resolved** — defaults and live DB settings replaced with sample identity above. |
| 2 | `config/settings.php:15` | Default captain name `HON. JUAN DELA CRUZ`. | medium | **Resolved** — now `Sample Punong Barangay`. |
| 3 | `privacy.php:104-105` | Real person's name in the privacy contact section. | medium | **Resolved** — name now `Capstone Project Team`; email `coding1234.e@gmail.com` provided by User. |
| 4 | `config/settings.php:23` | `app_base_url` empty fell back to request host. | medium | **Resolved** — default and live DB setting are now `https://indigencyportal.infinityfreeapp.com`. |
| 5 | `staff/seal.png`, `staff/bagong.png` | Tracked files are placeholder graphics, not real seals; live copies are 0 bytes. | low | **Mitigated** — `config/certificate_render.php` `certificate_logo()` now checks `@filesize($path) > 0` and falls back to text placeholders; deployed live. Optionally upload placeholders or remove image rendering later. |
| 6 | `index.html:636`, `staff/claim-stub.php:100` | Secondary caption says only "Student capstone project (demo only)" and omits the full warning. | low | Open (optional) — left as-is to avoid printable-stub/layout churn. |
| 7 | live domain | Google Search Console verification file exists live (`/googlef2de662949f7f385.html`, 53 bytes) but is not tracked in repo. | low | User will check Search Console directly; no change needed. |
| 8 | `staff/auth.php:26` | `AUTH_DUMMY_PASSWORD_HASH` hardcoded bcrypt-style constant used only to equalize login timing for unknown users. Not a real password/key. | low | Open (optional) — optional cleanup; no credential leak. |

## Already safe

- Capstone notices are present on all public pages checked and include the explicit "Do not enter real personal information" warning.
- `SAMPLE - NOT VALID` watermark is enabled by default (`config/settings.php`) and confirmed `"1"` in live settings.
- Officials in defaults are sample/placeholder values (`Sample` members, secretary, treasurer, SK chair, captain).
- `config/database.example.php` uses placeholder credentials only; `config/database.php` is gitignored.
- No sample/resident personal data inserted in `schema.sql`; no tracked real resident data, passwords, or keys.
- No external scripts, redirects, analytics, or Google tags on public pages; vendor JS is local (`assets/vendor/qrcode.min.js`, `assets/vendor/html5-qrcode.min.js`).
- Verification page (`verify.php`) shows minimal data only (masked name, status, fingerprint).
- Bilingual layout (`lbl-en`/`lbl-fil`, `bi-block`, `data-lang`) preserved on edited notices.

## Checks run

- `php -l` on all tracked PHP files: clean.
- `php tests/unit.php`: all unit checks passed.
- `git diff --check`: clean.
- Live checks after deploy: notices present on index/track/verify/privacy/flyer/staff login; privacy shows `Capstone Project Team` + `coding1234.e@gmail.com`; flyer shows `Barangay Sample` / `Sample City`; tracking fake request `IND-20261201-SMPL01` with last name `Sample` returns `Certificate of Indigency` / `Approved`.
