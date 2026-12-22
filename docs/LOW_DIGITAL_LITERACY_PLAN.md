# Low Digital Literacy Accessibility Plan

Status: **Draft for your answers** — not implemented yet.
Date: 2026-12-22

## How to answer this file

You can answer directly in this file (or just tell me the answers in chat):

- Put an `x` inside a checkbox to choose it, like `[x]`.
- Write your answer after `Answer:` on the blank lines.
- Save the file, then tell me "answered" — I'll read your choices and start.

---

## 1. Questions for you (please answer these)

### Q1. Language — which language(s) should the resident portal use?
- [ ] English + Filipino (Tagalog) labels side by side
- [ ] Filipino (Tagalog) only
- [ ] English + Filipino + Hiligaynon (Bacolod / Barangay Estefania)
- [ ] Other: ______________________________________________

Answer: ______________________________________________

### Q2. Scope — which site(s) should get these changes?
- [ ] Main portal only (`kilo-work`, multi-document)
- [ ] Main portal first, then clearance-only capstone site
- [ ] Both at the same time
- [ ] Other: ______________________________________________

Answer: ______________________________________________

### Q3. Which parts should I build first? (tick all you approve)
- [ ] Phase 1: bilingual plain-language labels & hints
- [ ] Phase 1: "Which document do I need?" helper
- [ ] Phase 1: 3-step form (What do you need? → Your details → Review & submit)
- [ ] Phase 1: bigger tap targets / choice cards instead of dropdowns
- [ ] Phase 1: friendlier field-level errors + age display
- [ ] Phase 1: reference-number safety (copy, print/save claim stub, QR, prefilled Track link)
- [ ] Phase 1: "Remember on this device" option on Track page
- [ ] Phase 1: visible help card (office hours, location, contact, what to bring)
- [ ] Phase 1: accessibility pass (small phones, screen reader, contrast, zoom)
- [ ] Phase 2: staff-assisted / walk-in encoding form
- [ ] Phase 2: reprint claim stub from staff dashboard
- [ ] Phase 2: printable "Paano mag-request" flyer with QR code
- [ ] Phase 2: SMS notification (only if a real SMS gateway is available)
- [ ] Phase 3: usability test with ~5 residents + fix top friction points

Answer / comments: ______________________________________________

### Q4. Office details to show on the help card (optional — leave blank if not ready)
- Barangay office hours: ______________________________________________
- Location / address: ______________________________________________
- Contact number: ______________________________________________
- What residents should bring when claiming: ______________________________________________

### Q5. "Remember on this device" — is it okay to save the reference number and last name in the phone's browser storage?
- [ ] Yes, with a "Forget" button
- [ ] No, skip this
- [ ] Maybe later

Answer: ______________________________________________

### Q6. Anything else you want changed or added?
______________________________________________
______________________________________________

---

## 2. The plan

### Goal
Make the resident portal usable by people with low digital literacy
(first-time smartphone users, seniors, low reading confidence) without changing
the core request / tracking / verification workflow.

### Guiding principles
- **One thing at a time** — short numbered steps instead of one long form.
- **Plain bilingual wording** — English + chosen local language, examples instead of jargon.
- **Tap, don't type** — big tappable choices, larger text and buttons.
- **Never lose the reference number** — copy, print, QR, easy way back to tracking.
- **Human help always visible** — office hours, location, contact, "ask staff to help."
- **Works on cheap phones / slow data** — light pages, high contrast, 48px touch targets.

### Phase 1 — Quick wins (no database changes, main portal first)
1. **Bilingual plain-language labels & hints**  
   e.g. "First Name / Unang Pangalan", "Birthdate / Kaarawan", "Address / Tirahan".
   Add one-line explanations for confusing documents (Cedula, Good Moral,
   First-Time Jobseeker, Business Clearance).
2. **"Which document do I need?" helper**  
   A short guide or 3–4 simple questions above the form that points to the
   right document type, plus "Not sure? Ask barangay staff."
3. **3-step form**  
   1) What do you need? → 2) Your details → 3) Review & submit. Shows
   "Step 1 of 3", Back/Next, keeps answers, validates each step.
4. **Bigger, clearer controls**  
   Replace document-type and sex dropdowns with large visible choice cards;
   16px+ inputs (prevents phone zoom), clear focus outlines, proper labels for
   screen readers.
5. **Friendlier errors**  
   Message directly under the problem field + summary at top, auto-scroll/focus
   to the first mistake, plain wording. Show computed age next to birthdate
   ("Age 24 — eligible").
6. **Protect the reference number**
   - Success screen: big reference number, **Copy** button, **Print/Save claim
     stub**, QR, and simple next steps ("Wait for review → check status → bring
     ID when claiming").
   - Track page: show example format `IND-YYYYMMDD-XXXXXX`, auto-fix spaces/case,
     "Where do I find this?" help, and QR/link that prefills the reference
     (`track.php?ref=...`; last name still required).
   - Optional "Remember on this device" for reference + last name, with a
     "Forget" button.
7. **Help card**  
   Office hours, location, contact, "Ask a family member or barangay staff to
   help you," and "What to bring when claiming."
8. **Accessibility check**  
   320px phone width, Android Chrome, keyboard, screen reader, contrast, 200%
   zoom, slow connection.

### Phase 2 — Assisted channels (staff side, small features)
- **Staff "New request (walk-in/assisted)"** form with immediate printable claim stub.
- **Reprint claim stub** from the staff dashboard (for residents who lose their reference).
- **Printable one-page "Paano mag-request" flyer** with big steps + portal QR
  for the barangay hall / purok bulletin boards.
- SMS notification only if a real gateway is available — InfinityFree has no
  built-in SMS/email, so treat as future unless you provide one.

### Phase 3 — Test with real users
- Test with ~5 residents (include seniors / first-time smartphone users): can
  they request a document and track it with no help? Measure completion, time,
  and where they get stuck.
- Short Filipino feedback form; fix the top 3 friction points.
- Re-run `php tests/unit.php` + phone/desktop checklist.

### Open questions before implementing
- Language: Filipino only, or Filipino + Hiligaynon (Bacolod / Barangay Estefania)?
- Apply Phase 1 to main portal only, or also adapt the clearance-only capstone?
- Start with Phase 1 step-by-step form + bilingual copy?
