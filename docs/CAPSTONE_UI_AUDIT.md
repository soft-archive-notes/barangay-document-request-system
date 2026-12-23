# Capstone UI / Text Audit — Phase 1

Repo: `/root/barangay-document-request-system`, branch `kilo-work`, based on commit `411ee34` (Kilo commit `c6f973a`). OpenCode review notes below marked "OpenCode review"; live FTP checks done by OpenCode.
Reviewer: Kilo (testing, review, UI text, documentation). Scope: Phase 1 Kilo-owned UI/text only. No database, schema, core PHP, secrets, deploy, or push touched.

## 1. Changes made (UI text only)

Updated the public capstone disclaimer on public pages from:

> `Student capstone project. Not an official government website. Demo only: use sample data.`

to:

> `Student capstone project. Not an official government website. Demo only: use sample data. Do not enter real personal information.`

Bilingual Filipino counterpart added to the same notice boxes:

> `Proyekto ng estudyante. Hindi ito opisyal na website ng gobyerno. Demo lamang: gumamit ng sample data. Huwag maglagay ng tunay na personal na impormasyon.`

Files edited (text/markup/CSS only):

| File | Change |
|------|--------|
| `index.html:233-236` | Bilingual capstone-notice box updated (EN + FIL). `bi-block`/`lbl-en`/`lbl-fil` structure preserved. |
| `track.php:220-223` | Bilingual capstone-notice box updated (EN + FIL). |
| `verify.php:240-242` | English-only capstone-notice box updated. |
| `staff/login.php:77-79` | English-only capstone-notice box updated. |
| `flyer.php:110` | Footer span updated (English only, matches existing footer style). |
| `privacy.php` | Added visible `.capstone-notice` box near the top (below the Back link, before section 1); added matching CSS rule; updated section 1 "Who we are" paragraph (line 59) to include the explicit warning. |

`staff/claim-stub.php:100` uses different wording (`Barangay Service Portal — Student capstone project (demo only)`, a stub-sub line rather than the capstone notice box) and was intentionally left unchanged to avoid altering printable-stub layout.

No inline JavaScript was changed, so `node --check` was not required.

## 2. Audit findings — deceptive-looking / real-data items

Severity: high / medium / low. Owner: who should decide/act (OpenCode = code/database/config, User/Rico = scope/product decision, Kilo = text/docs). File names only for any secret-looking items; no values are reproduced.

| # | File:line | Finding | Severity | Owner | Recommended action |
|---|-----------|---------|----------|-------|--------------------|
| 1 | `config/settings.php:10-14` | Defaults contain real-sounding barangay identity: name `Barangay Estefania`, city `Bacolod City`, address line, contact numbers `034 - 433 - 5108; 034 - 707 - 0817`, motto `ASENSO ESTEFANIA!`. These are defaults, not live DB values, but read as real if an admin never overrides them. | medium | OpenCode + User | Make defaults explicitly sample/placeholder, or require admin to set real values; confirm with User before changing defaults. |
| 2 | `config/settings.php:15` | Default captain name `HON. JUAN DELA CRUZ`. "Juan dela Cruz" is the Filipino placeholder-person equivalent (clearly sample), but still an official-sounding name in defaults. | low | OpenCode | Mark clearly as sample or neutralize default. |
| 3 | `config/settings.php:16-19` | Council/SK/secretary/treasurer defaults use `SAMPLE MEMBER N`, `HON. SAMPLE SK CHAIRMAN`, `SAMPLE SECRETARY`, `SAMPLE TREASURER`. Safe — clearly marked sample. | low | — | No action. |
| 4 | `staff/seal.png` | OpenCode review: this tracked file is a **placeholder** (600x600 graphic reading "BARANGAY OFFICIAL SEAL (placeholder)"), not a real seal. Live `/htdocs/staff/seal.png` was verified as **0 bytes**; `config/certificate_render.php:10-16` checks only `file_exists()`, so the live certificate may render a broken `<img>` instead of the fallback text placeholder. | medium | OpenCode | Add an empty-file/size guard in `certificate_logo()` so missing/0-byte files fall back to text, and/or upload the placeholder image; verify live certificate output. |
| 5 | `staff/bagong.png` | OpenCode review: this tracked file is a **placeholder** (600x300 graphic reading "LOGO PLACEHOLDER"), not the real Bagong Pilipinas image. Live `/htdocs/staff/bagong.png` was verified as **0 bytes**; same `file_exists()` caveat as above. | medium | OpenCode | Same as seal: guard empty files and/or upload placeholder; verify live certificate output. |
| 6 | `staff/auth.php:26` | `AUTH_DUMMY_PASSWORD_HASH` is a hardcoded bcrypt-style constant used only to equalize login timing when a username does not exist. It is a dummy hash, not a real password or key (value not reproduced). | low | OpenCode | Optional: replace with a generated constant or leave as-is; no credential leak. |
| 7 | `config/database.example.php:11,17` | Example config contains a placeholder `$password = "your-database-password";`. Clearly an example file, not a real credential. | low | — | No action; ensure real `config/database.php` stays untracked/secret (it is). |
| 8 | `privacy.php:102` | External link to `https://www.privacy.gov.ph` (National Privacy Commission). Legitimate government reference, not deceptive. | low | — | No action. |
| 9 | `index.html`, `track.php`, `verify.php`, `flyer.php` | All external resources are local (`assets/vendor/qrcode.min.js`, `assets/portal.js`, `assets/portal.css`) or internal same-origin links with `rel="noopener"`. No external scripts, redirects, analytics, or Google tags found on public pages. | low | — | No action. |
| 10 | (none tracked) | No Google Search Console / site-verification HTML file is tracked in the repo. Could not confirm live-site verification setup without opening deployed config/secrets (out of scope). | low | User | Confirm whether GSC verification is required/live on `indigencyportal.infinityfreeapp.com`. |

## 3. Already safe

- Capstone disclaimer notices are present on all public pages checked (`index.html`, `track.php`, `verify.php`, `staff/login.php`, `flyer.php`, `privacy.php`) and now include the explicit "Do not enter real personal information" warning.
- `SAMPLE - NOT VALID` watermark is enabled by default (`config/settings.php:20`, `watermark_enabled => "1"`); disabling requires explicit admin confirmation (`settings.php:145-148`).
- Officials in defaults are largely marked sample (`SAMPLE MEMBER N`, `SAMPLE SECRETARY`, `SAMPLE TREASURER`, `HON. SAMPLE SK CHAIRMAN`).
- No sample/resident personal data inserted in `schema.sql`.
- No real resident data, passwords, or keys committed.
- No external scripts, redirects, analytics, or Google verification files on tracked public pages.
- Bilingual layout (`lbl-en`/`lbl-fil`, `bi-block`, `data-lang`) preserved on all edited notices.

## 4. Items needing OpenCode or User decision

1. `config/settings.php` defaults — real-sounding barangay name/city/address/contact/motto and captain name. Decide whether to neutralize defaults (OpenCode) and confirm product stance (User/Rico).
2. `staff/seal.png` / `staff/bagong.png` — real seal/logo images used on certificates. Decide replacement with placeholder or removal (User/Rico scope; OpenCode implementation).
3. `staff/auth.php:26` — hardcoded dummy hash constant in source (OpenCode cleanup).
4. Live-site Google Search Console verification status (User check on the live domain).

## 5. Checks run

- `php -l` on all tracked PHP files: no syntax errors (46 files checked).
- `php tests/unit.php`: all unit checks passed.
- `git diff --check`: clean (no whitespace errors).
- No inline JavaScript changed, so `node --check` not applicable.
