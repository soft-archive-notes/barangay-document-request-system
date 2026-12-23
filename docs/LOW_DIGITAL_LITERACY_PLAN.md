# Low Digital Literacy Accessibility Plan

Status: **Approved & finalized** — ready for implementation.  
Date: 2026-12-22

---

## 1. Confirmed Decisions

### Q1. Language — which language(s) should the resident portal use?
- [x] English + Filipino (Tagalog) labels side by side
- [ ] Filipino (Tagalog) only
- [ ] English + Filipino + Hiligaynon (Sample City / Barangay Sample)
- [ ] Other: ______________________________________________

Answer: **English + Filipino (Tagalog) side by side**, paired with a clean language toggle (`Bilingual | English | Filipino`) so small screens (320px) stay uncluttered and readable.

### Q2. Scope — which site(s) should get these changes?
- [ ] Main portal only (`kilo-work`, multi-document)
- [x] Main portal first, then clearance-only capstone site
- [ ] Both at the same time
- [ ] Other: ______________________________________________

Answer: **Main portal (`kilo-work`) first**, then port the proven patterns to the clearance-only capstone site.

### Q3. Which parts should I build first?
- [x] Phase 1: bilingual plain-language labels & hints
- [x] Phase 1: "Which document do I need?" helper
- [x] Phase 1: 3-step form (What do you need? → Your details → Review & submit)
- [x] Phase 1: bigger tap targets / choice cards instead of dropdowns
- [x] Phase 1: friendlier field-level errors + age display
- [x] Phase 1: reference-number safety (copy, print/save claim stub, QR, prefilled Track link)
- [x] Phase 1: "Remember on this device" option on Track page
- [x] Phase 1: visible help card (link/reference to existing office availability already on the website; no private contact number; paper stub fallback for elderly/walk-in residents)
- [x] Phase 1: accessibility pass (small phones, screen reader, contrast, zoom)
- [x] Phase 2: staff-assisted / walk-in encoding form
- [x] Phase 2: reprint claim stub from staff dashboard
- [x] Phase 2: printable "Paano mag-request" flyer with QR code
- [ ] Phase 2: SMS notification (only if a real SMS gateway is available)
- [x] Phase 3: usability test with ~5 residents + fix top friction points

Answer / comments: **Build all of Phase 1 first**, then Phase 2 (excluding SMS unless a real SMS gateway is provided later), followed by Phase 3 usability testing with ~5 residents.

### Q4. Office details to show on the help card
- **Barangay office hours:** Already displayed on the website — reuse/link to the existing office availability info instead of duplicating or hard-coding a new schedule.
- **Location / address:** Already established on the website; keep existing details.
- **Contact number:** **Omitted for privacy** — do not publish a contact number on the help card.
- **What residents should bring when claiming:** Keep the existing claiming flow and retain the **paper claim stub** as the primary fallback for elderly residents or those without smartphones/internet access.

### Q5. "Remember on this device" — save reference number and last name in browser storage?
- [x] Yes, with a "Forget" button
- [ ] No, skip this
- [ ] Maybe later

Answer: **Yes, opt-in with a clear "Forget / Clear saved data" button**, plus an **optional "Reuse my previous details"** feature so returning residents can quickly prefill previously entered form fields (name, birthdate, address, etc.) on the same device to make repeat requests faster. Include a clear warning not to turn this on when using a shared device or public kiosk.

### Q6. Additional features & changes
- **Text-size toggle (`A- / A+`)** at the top of the form for seniors and low-vision users.
- **Language switcher** (`Bilingual | English | Filipino`) so labels stay compact and scannable on 320px phones.
- **Optional "Reuse my previous details" prefill** stored locally in the browser (`localStorage`), disabled by default, with one-tap prefill and a clear "Forget / Clear" button.
- **Shared-device / kiosk privacy warning** next to both "Remember on this device" and "Reuse my previous details."
- **No private contact number** shown on the help card; keep office availability as already shown on the website and emphasize the **paper claim stub** fallback for elderly/walk-in residents.

---

## 2. Finalized Implementation Plan

### Goal
Make the resident portal usable by people with low digital literacy (first-time smartphone users, seniors, low reading confidence) without changing the core request / tracking / verification workflow.

### Guiding principles
- **One thing at a time** — short numbered steps instead of one long form.
- **Plain bilingual wording** — English + Filipino (Tagalog), examples instead of jargon.
- **Tap, don't type** — big tappable choices, larger text and buttons, optional reuse of past inputs.
- **Never lose the reference number** — copy, print/save paper claim stub, QR, easy way back to tracking.
- **Human help & paper fallback always visible** — point to existing office availability and keep the paper claim stub workflow for elderly residents or those without devices.
- **Works on cheap phones / slow data** — light pages, high contrast, 48px touch targets, 320px mobile support.

### Phase 1 — Quick wins (no database changes, main portal `kilo-work` first)
1. **Bilingual plain-language labels, hints & language switcher**  
   Side-by-side English + Filipino labels (e.g., "First Name / Unang Pangalan", "Birthdate / Kaarawan", "Address / Tirahan"), plus a `Bilingual | English | Filipino` toggle at the top so small screens stay clean. Add one-line explanations for confusing documents (Cedula, Good Moral, First-Time Jobseeker, Business Clearance).
2. **Text-size toggle (`A- / A+`)**  
   Simple top-level font-size control so seniors can enlarge text easily without pinching to zoom.
3. **"Which document do I need?" helper**  
   A short guide or 3–4 simple questions above the form that points to the right document type, plus "Not sure? Ask barangay staff."
4. **3-step form**  
   1) What do you need? → 2) Your details → 3) Review & submit. Shows "Step 1 of 3", Back/Next, preserves answers, validates each step.
5. **Bigger, clearer controls**  
   Replace document-type and sex dropdowns with large visible choice cards; 16px+ inputs (prevents mobile auto-zoom), 48px+ touch targets, clear focus outlines, proper labels for screen readers.
6. **Friendlier errors & live age check**  
   Error message directly under the problem field + summary at top, auto-scroll/focus to the first mistake, plain wording. Show computed age next to birthdate ("Age 24 — eligible").
7. **Protect the reference number**
   - **Success screen:** big reference number, **Copy** button, **Print/Save paper claim stub**, QR code, and simple next steps ("Wait for review → check status → bring ID and claim stub when claiming").
   - **Track page:** show example format `IND-YYYYMMDD-XXXXXX`, auto-fix spaces/case, "Where do I find this?" help, and QR/link that prefills the reference (`track.php?ref=...`; last name still required).
8. **Optional local-device convenience (with privacy guardrails)**
   - **"Remember on this device"** on the Track page (reference number + last name) with a prominent **"Forget"** button.
   - **"Reuse my previous details"** on the request form (opt-in browser `localStorage` save/prefill of resident details so repeat requests are faster), with a prominent **"Clear saved details"** button.
   - Short bilingual notice on both: do not enable on shared phones, internet cafés, or public kiosks.
9. **Help card (privacy-safe)**  
   Reference/link to the office availability already on the website, note that residents can ask a family member or barangay staff for help, and highlight the **paper claim stub** option for elderly residents who cannot use the online portal. Do **not** include a personal contact number.
10. **Accessibility pass**  
    Test at 320px phone width, Android Chrome, keyboard navigation, screen reader labels, color contrast, 200% zoom, and slow connections.

### Phase 2 — Assisted channels (staff side, small features)
- **Staff "New request (walk-in/assisted)"** form with immediate printable **paper claim stub** for elderly residents and walk-ins.
- **Reprint claim stub** from the staff dashboard (for residents who lose their reference number).
- **Printable one-page "Paano mag-request" flyer** with big visual steps + portal QR code for the barangay hall / purok bulletin boards.
- **SMS notification:** deferred / out of scope for now (InfinityFree has no built-in SMS/email; revisit only if a real SMS gateway is provided).

### Phase 3 — Usability test & port to capstone site
- Test with ~5 residents (include seniors and first-time smartphone users): verify they can request a document, optionally reuse details, and track status with minimal help.
- Collect feedback via a short Filipino feedback form; fix the top 3 friction points.
- Re-run `php tests/unit.php` + phone/desktop accessibility checklist.
- Port the proven Phase 1 & Phase 2 patterns to the clearance-only capstone site.

---

# Phase 4 — Government Readiness & Grant Features

Moved to the workspace root: [`PHASE4_GOVERNMENT_READINESS_PLAN.md`](../PHASE4_GOVERNMENT_READINESS_PLAN.md) (Proposed — not approved yet).
