# Capstone UI Audit — Phase 1

Scope: public-facing text/markup and tracked files that could look deceptive or conflict with "Fake data only. No real seal or officials' names." No database, migration, or live-site content changes.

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

## OpenCode review fixes

- `config/certificate_render.php:10-16` — `certificate_logo()` now checks `@filesize($path) > 0`, so a tracked-but-empty `seal.png`/`bagong.png` falls back to the text placeholder instead of a broken `<img>`. Reason: live `/htdocs/staff/seal.png` and `/htdocs/staff/bagong.png` were verified at **0 bytes**.
- Corrected the audit: the tracked `staff/seal.png` and `staff/bagong.png` are **placeholders** (600x600 "BARANGAY OFFICIAL SEAL (placeholder)" and 600x300 "LOGO PLACEHOLDER"), not real seals/logos. No real seal was found in the repo.

## Findings

| # | File:line | Finding | Severity | Owner | Recommended action |
|---|-----------|---------|----------|-------|--------------------|
| 1 | `config/settings.php:10-14` | Real-sounding default barangay identity and contact details: `Barangay Estefania`, `Bacolod City`, address, phone numbers, motto `ASENSO ESTEFANIA!`. Live DB values may also contain these; defaults read as real if not overridden. | high | OpenCode + User | Decide whether to neutralize defaults to clearly placeholder values and replace demo DB settings after backup. |
| 2 | `config/settings.php:15` | Default captain name `HON. JUAN DELA CRUZ` is an official-sounding name (though a common placeholder). | medium | OpenCode + User | Change to an explicitly sample name (e.g. `HON. SAMPLE CAPTAIN`) or keep after policy decision. |
| 3 | `privacy.php:104-105` | Real person's name and personal email in the privacy contact section. | medium | User | Provide a generic capstone contact/email (or confirm a different contact) before replacing; no working email should be invented. |
| 4 | `config/settings.php:23` | `app_base_url` is empty by default and falls back to the current request host (`indigencyportal.infinityfreeapp.com`), so QR codes/certificates can imply an official site. | medium | OpenCode + User | Confirm intended base URL or add demo-only wording/placeholder in certificate/QR contexts. |
| 5 | `staff/seal.png`, `staff/bagong.png` | Tracked files are placeholders, not real seals. Live copies are 0 bytes; renderer guard added in `config/certificate_render.php`. | low | OpenCode (done) / User | Optionally upload the placeholder images or remove image rendering; verify certificate output after deploy. |
| 6 | `index.html:636`, `staff/claim-stub.php:100` | Secondary caption says only "Student capstone project (demo only)" and omits "Do not enter real personal information." | low | Kilo (optional) | Left as-is to avoid printable-stub/layout churn; can be tightened later if desired. |
| 7 | (none tracked) | No Google Search Console verification file tracked in the repo. | low | User | Confirm whether GSC verification is configured on the live domain. |
| 8 | `staff/auth.php:26` | `AUTH_DUMMY_PASSWORD_HASH` hardcoded bcrypt-style constant used only to equalize login timing for unknown users. Not a real password/key. | low | OpenCode (optional) | Optional cleanup; no credential leak. |

## Already safe

- Capstone notices are present on all public pages checked and include the explicit "Do not enter real personal information" warning.
- `SAMPLE - NOT VALID` watermark is enabled by default (`config/settings.php:20`); disabling requires explicit admin confirmation.
- Officials in defaults are mostly explicitly sample (`SAMPLE MEMBER N`, `SAMPLE SECRETARY`, `SAMPLE TREASURER`, `HON. SAMPLE SK CHAIRMAN`).
- `config/database.example.php` uses placeholder credentials only; `config/database.php` is gitignored.
- No sample/resident personal data inserted in `schema.sql`; no tracked real resident data, passwords, or keys.
- No external scripts, redirects, analytics, or Google tags on public pages; vendor JS is local (`assets/vendor/qrcode.min.js`, `assets/vendor/html5-qrcode.min.js`).
- Verification page (`verify.php`) shows minimal data only (masked name, status, fingerprint).
- Bilingual layout (`lbl-en`/`lbl-fil`, `bi-block`, `data-lang`) preserved on edited notices.

## Items needing User/Rico decision

1. Neutralize `config/settings.php` defaults (barangay identity, contact numbers, motto, captain name) and replace live demo settings/requests with fake data after a DB backup?
2. Replace `privacy.php` contact name/email with a generic capstone contact (provide the contact to use).
3. Confirm intended `app_base_url` / QR domain wording.
4. Confirm whether Google Search Console verification is configured for the live domain.

## Checks run

- `php -l` on all tracked PHP files: clean.
- `php tests/unit.php`: all unit checks passed.
- `git diff --check`: clean.
- No inline JavaScript changed, so `node --check` not applicable.
