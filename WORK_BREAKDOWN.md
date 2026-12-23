# Work Breakdown — Remaining Work

Last updated: 2026-12-22
Companion docs: `PHASE4_GOVERNMENT_READINESS_PLAN.md` (what/why),
`docs/MIGRATION.md` (SQL), `docs/USABILITY_TEST.md` (test plan), `HANDOFF.md`.

## Where things stand

| State | Item |
|---|---|
| Live | Low-digital-literacy release (`a4968f2`) — deploy completed 2026-12-22 |
| Built, not committed | `staff/db-upgrade.php` — admin page that applies the missing migration from the browser |
| Blocked on you | Live database migration (this device cannot reach the InfinityFree DB) |
| Planned | Phase 4 features (main portal 4A–4F, capstone 4G) |
| Stale | Second repo copy inside the Ubuntu proot (`/root/barangay-document-request-system`), 12 commits behind |

**Who does what:** *You* = needs a browser, phpMyAdmin, or a decision.
*Me* = code, commit, push, deploy, verification.

**Ground rules learned today**
- Never edit `deploy.sh` while a deploy is running — it corrupted the 12:01 deploy.
- Batch all schema changes into **one** migration bundle per deploy.
- Before every commit: `php -l`, `php tests/unit.php`, `git diff --check`.
- No secrets, passwords, or resident data in any file.

---

## Track 0 — Close out what is in flight (do this first)

| # | Task | Owner | Files | Done when |
|---|---|---|---|---|
| 0.1 | Commit + deploy the admin DB-upgrade page and its admin link | Me | `staff/db-upgrade.php`, `staff/admin.php` | Page reachable at `staff/db-upgrade.php` as admin |
| 0.2 | Back up the live DB, then run **Staff accounts → Database Upgrade** (type `UPGRADE`) | You | — | Page shows "Everything is applied" |
| 0.3 | Verify: open an approved certificate, scan its QR, load `track.php` | Me | — | QR page resolves, no PHP errors |
| 0.4 | Sync the stale proot clone to `origin/kilo-work` | Me | — | `git status` clean, no divergence |
| 0.5 | Update `HANDOFF.md`, `EXECUTION_STATUS.md`, `~/LOG.md` | Me | — | Handoff reflects real state |

---

## Track 1 — Main portal (`kilo-work`), Phase 4

Split by **whether a database change is needed**, so each group ships in one deploy.

### Group A — no schema change (safe to ship any time)

| # | Task | Files | Acceptance | Size |
|---|---|---|---|---|
| 1A | Move bilingual consent to step 1 + versioned privacy notice | `index.html`, `api/submit-request.php`, `config/requests.php`, `privacy.php`, `staff/settings.php` | Cannot reach step 2 without consent; version stored per request; server still rejects missing consent | M |
| 1B | Processing-time targets (Citizen's Charter) | `staff/settings.php`, `index.html`, `track.php`, `staff/claim-stub.php`, `staff/dashboard.php` | Target date shown on success, track, stub, dashboard; overdue highlighted | M |
| 1C | White-label profile export/import + `docs/WHITE_LABEL.md` | `config/settings.php`, new admin page, docs | Fresh install + profile import = branded portal, no code edits | L |
| 1D | One-click DB backup download | new `staff/backup.php` | Downloads gzip/SQL, never stored in `htdocs`, logged, "last backup" age shown | M |
| 1E | Printable daily release log | new `staff/release-log.php` | One page per day, signature lines, prints cleanly | S |

### Group B — one migration bundle (build together, deploy once)

| # | Task | Schema | Acceptance | Size |
|---|---|---|---|---|
| 1F | Tamper-evident audit log | `logs.prev_hash`, `logs.entry_hash` | Chain verifies; tampering detected; views/prints/reprints logged | M |
| 1G | Request source | `requests.source` | Walk-in rows tagged; online default | S |
| 1H | Retention + purge + verification tombstone | `requests.*` purge job, new `verification_tombstones` | Dry-run preview, typed confirm, audit entry, QR still says Expired/Revoked after purge | L |
| 1I | Minimal-disclosure QR + expiry/revocation | `verification_expires_at`, `verification_revoked_at`, `verification_revoked_reason`, settings HMAC key | Public page shows only Valid/Expired/Revoked + masked name; old QRs still work | L |
| 1J | Fees / exemptions / OR | `fee_amount`, `fee_exempt`, `exemption_code`, `or_number`, `released_at`, `released_by` | Exempt shows waived; OR reconciliation matches stubs; no OR required when exempt | M |

### Group C — depends on Group B

| # | Task | Files | Acceptance | Size |
|---|---|---|---|---|
| 1K | Grant-ready analytics dashboard | new `staff/reports.php` | KPIs match manual SQL; monthly CSV + printable report; small cells suppressed | L |
| 1L | Treasurer reconciliation CSV | `staff/reports.php` | Date-range CSV, formula-safe, logged | S |
| 1M | Revoke QR action | `staff/dashboard.php` | Revoked shows on verify page; reason logged | S |

---

## Track 2 — Clearance capstone (`capstone-clearance`)

Port only what the pilot needs; do **not** merge main into it.

| # | Task | Schema | Acceptance | Size |
|---|---|---|---|---|
| 2A | Accessibility port (bilingual toggle, text size, inline errors, claim stub) | none | Matches main behaviour; clearance wording only | M |
| 2B | One-tap purpose chips | none | 48px+ chips, Other reveals details, allowed list still validated | S |
| 2C | Masked QR verification page | `verification_code`, `verification_expires_at`, `verification_revoked_at`, `released_at` | Valid/Released/Expired/Revoked + masked name; live phone scan works | L |
| 2D | Bilingual rejection/approval templates | `remarks_code` | Chips in staff form; track page renders template in chosen language | M |
| 2E | Anonymous UX metrics | new `ux_events` | Funnel, step-1→submit time, error counts, 1–5 rating; no PII, no IP | L |

---

## Track 3 — Validation (needs real residents)

| # | Task | Owner | Done when |
|---|---|---|---|
| 3A | Run the usability test with 5–8 residents | You | Notes captured per participant |
| 3B | Fill in `docs/USABILITY_TEST.md` results | Me + you | Summary table + findings list |
| 3C | Fix findings (new small tasks here) | Me | Re-tested |

---

## Decision queue (blocks the listed task)

| Decision | Blocks | Suggested default |
|---|---|---|
| Retention periods (requests / logs / UX events) | 1H, 2E | 2 years requests, 1 year logs, 180 days UX |
| Does QR verification expire? How many days? | 1I, 2C | 1 year, 0 = never |
| Fee schedule + approved exemptions | 1J, 1L | Per document, RA 11261 / indigency / senior / PWD |
| Capstone gets QR verification (scope change) | 2C | Yes — strongest defense demo |
| UX metrics on main too, or capstone only | 2E | Capstone only first |
| Branding: uploads vs server-managed seal/logo | 1C | Uploads with image validation |
| Hosting cron available? | 1D, 1H | No on InfinityFree → manual + optional external cron |

---

## Suggested sequence

1. **0.1 → 0.2 → 0.3** (unblock the migration)
2. **1A + 1B** (compliance + charter, no schema)
3. **Group B bundle** (1F–1J) in one deploy
4. **1K** (analytics — the grant story)
5. **2A → 2B → 2D** (capstone quick wins, no schema)
6. **2C → 2E** (capstone migration bundle)
7. **3A → 3B → 3C** (validation)
8. **1C, 1D, 1E, 1L, 1M** (polish / replication / continuity)

## What can run in parallel

- **Parallel-safe:** new standalone pages (`staff/reports.php`, `staff/backup.php`, `staff/release-log.php`), capstone-only work, docs.
- **Must be serialized:** `staff/dashboard.php`, `index.html`, `config/settings.php`, `schema.sql`, `docs/MIGRATION.md` — shared by several tasks.
- I can hand isolated new-file tasks to subagents; anything touching the DB or shared files stays single-threaded.

## Helpers that already exist (less work than it looks)

`config/schema.php` (`db_has_column`, `db_table_columns`), `config/settings.php` (`get_settings`/`set_setting`),
`staff/auth.php` (`log_action`, `check_token`, `page_top`), `config/ratelimit.php`,
`config/office.php`, `assets/vendor/qrcode.min.js`, `staff/claim-stub.php`, `flyer.php`.

---

## Execution plan for `kilo-work` (2026-12-23)

Goal: finish everything on the main portal first (branch `kilo-work`), one
small verified slice at a time. The capstone branch only receives the proven
parts afterward.

### Workstreams (divided so they can run in parallel)

| Stream | Tasks | Owns (shared files) | Can run in parallel? |
|---|---|---|---|
| **S1 — Compliance slice** | 1A consent on step 1 + versioned notice, 1B processing targets, survey button, edit-certificate fix | `index.html`, `privacy.php`, `config/settings.php`, `config/processing.php`, `config/requests.php` | Done this pass |
| **S2 — Audit log** | 1F hash chain, extra action logging | `config/audit.php`, `staff/logs.php`, `staff/auth.php`, `staff/retention.php` | Implemented in Group B pass |
| **S3 — Verification + retention** | 1H tombstones, 1I minimal QR + expiry/revocation, source column, retention page | `verify.php`, `config/verification.php`, `staff/retention.php`, `staff/dashboard.php` | Implemented in Group B pass |
| **S4 — Analytics** | 1C source column, 1K reports, 1L treasurer CSV | `config/reports.php`, new `staff/reports.php`, `staff/admin.php` link | Implemented on `kilo-work-reports` (stacked on Group B); safe parallel |
| **S5 — Fees / OR** | 1J fee fields, release flow, 1E release log | `staff/dashboard.php`, new `staff/release-log.php` | Serialize with S2 on dashboard |
| **S6 — White-label / backup** | 1C profile import/export, 1D backup page, docs | new files + `config/settings.php` | Last; low risk |

### Action checklist for the current slice (2026-12-23)

- [x] Move privacy consent checkbox to Step 1; keep a reminder on Step 3
- [x] Server still requires consent; request stores configurable notice version
- [x] Admin setting for privacy notice version + effective date
- [x] Processing-time targets: per-document working days, workdays, holidays
- [x] Show target release date on success screen, Track page, claim stub, staff dashboard (overdue highlighted)
- [x] Admin setting for survey link; button on success screen + Track result
- [x] Fix edit-certificate: Preview no longer resets fields/reason; Save error explains missing migration
- [x] Unit tests for processing targets, survey URL, privacy settings
- [x] `docs/SURVEY_PLAN.md` written (tool choice, questions, analysis, privacy)
- [x] Deploy `kilo-work` (background deploy of `5205d77` started; wait for completion notice)
- [ ] Verify live: submit request on phone, check target line, Track page, survey button
- [x] S2 + S3 core (Group B migration bundle) implemented on `kilo-work-groupb`
- [ ] Run Database Upgrade after Group B deploy, then verify live audit chain / retention / QR
- [x] S4 monthly analytics + treasurer CSV implemented on `kilo-work-reports` (stacked on Group B; no new schema)
- [x] S5 fees/exemptions/OR implemented on `kilo-work` (configurable Barangay Settings fee table + bilingual exemptions, additive migration, approve/release flow, public fee display, claim stub/Track/release log/reports/treasurer CSV); deployed + Database Upgrade applied + live-verified 2026-12-24 (remaining: configure actual fee amounts/exemptions in Barangay Settings)
- [ ] Port proven slices to `capstone-clearance` (Track 2)

### Course (order to follow)

1. Commit + push this slice → deploy `kilo-work` → admin runs **Database Upgrade**.
2. Build Group B (audit hash chain, source column, retention/tombstone, minimal
   QR, fees/OR) as **one migration bundle** and update `schema.sql` +
   `docs/MIGRATION.md` + `staff/db-upgrade.php` together.
3. Analytics dashboard (`staff/reports.php`) on top of the source column.
4. Capstone port: accessibility → purpose chips → rejection templates → masked
   verify → anonymous UX metrics.
5. Usability test + survey (30–50 respondents) → write findings + fixes.

### Rules for keeping this small

- One stream at a time on shared files (`index.html`, `staff/dashboard.php`,
  `config/settings.php`, `schema.sql`, `docs/MIGRATION.md`).
- Every migration gets added to `schema.sql`, `docs/MIGRATION.md`, and the
  `upgrade_steps()` list in `staff/db-upgrade.php` in the same commit.
- New standalone pages (`reports.php`, `backup.php`, `release-log.php`) can be
  delegated/parallelized because they don't edit shared files.
- Commit + push after every slice; deploy only when told.
