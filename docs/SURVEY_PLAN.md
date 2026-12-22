# Survey / Feedback Plan

Goal: collect evidence for the capstone/benefit pitch — usefulness, significance,
and how easy the site is to fill up — and turn it into improvement ideas.

## Tool choice

| Tool | Free tier | Why pick it | Watch out |
|---|---|---|---|
| **Google Forms** (recommended) | Unlimited responses | Works on low-end phones, auto-saves to Google Sheets, CSV export, no email collection needed | Needs a Google account; default look is plain |
| **JotForm** | 100 submissions/month, 5 forms | Nicer mobile layout, conditional questions, PDF reports | Free cap may be tight for 30–50 respondents × pilots; forms may show JotForm branding |
| **Microsoft Forms** | Free with school account | Good if the school already uses it | School account may lock responses to the org |

**Pick Google Forms** unless the capstone adviser asks for a branded form.
Set "Responses → Collect email addresses" to **OFF** so replies stay anonymous.
Use a short link (`forms.gle/...`) and a QR code for paper/flyer distribution.

## Where the link appears (already wired)

The admin sets the link in **Staff accounts → Barangay Settings →
Privacy Notice & Feedback → Survey / feedback link** (`survey_url`, https only).
Once set, the button appears:

1. **Success screen** after submitting a request — "Help us improve: short survey"
2. **Track Request result** — same button, bilingual
3. Later (optional): QR code on `flyer.php` and `staff/claim-stub.php`

The link opens in a new tab (`rel="noopener"`), is bilingual-labelled, and is
hidden when the setting is blank. No resident data is sent with the link.

## Survey structure (about 3 minutes)

Keep it short: 12–14 questions max. Mark only 3–4 as required.

### Section 1 — About you (optional, anonymous)
1. Are you a: Resident / Student / Barangay staff / Other? *(required)*
2. Which device did you use? Phone / Computer / Barangay kiosk / Staff-assisted
3. Age bracket: Under 18 / 18–29 / 30–44 / 45–59 / 60+ *(to see senior reach)*

### Section 2 — How easy it was to fill up
4. How easy was it to complete the request form? *(1 = Very hard … 5 = Very easy)*
5. How long did it take you to finish the form? Under 2 min / 2–5 min / 5–10 min / Over 10 min
6. Did you need help from someone else? No / Yes, family / Yes, staff / Yes, other
7. Which part was hardest? Choosing the document / Writing your details / Privacy consent / Taking the reference number / None
8. Did the English/Filipino labels and text-size buttons help? Yes / No / I did not notice them

### Section 3 — Benefits and significance
9. How useful is the online request system compared to going to the barangay hall? *(1–5)*
10. Did you understand the privacy notice and what happens to your data? *(1–5)*
11. Would you recommend this system to a neighbor or relative? *(1–5)*
12. What benefit did you notice most? Less waiting / Fewer trips / Clearer instructions / Reference number tracking / Faster service / Other

### Section 4 — Improvements (optional)
13. What should we improve first? (short box, max 1–2 sentences)
14. Anything else you want to tell us?

## Analysis for the capstone

- **Benefits/significance:** questions 9, 11, 12 → mean scores, % "useful/recommend",
  grouped by role and age bracket (senior reach).
- **Ease of filling up:** questions 4, 5, 6, 7, 8 → mean ease score, median time,
  top "hardest part" answers.
- **Privacy understanding:** question 10 → mean score; target ≥ 4.0.
- Export the Google Sheets CSV and keep a dated snapshot in the appendix; do not
  publish free-text answers that contain personal details.
- Target sample: 30–50 residents across at least one online-only and one
  staff-assisted (walk-in) session.

## Privacy and ethics notes

- Say plainly at the top of the form: **"Voluntary and anonymous. Do not write
  your name, address, or reference number."**
- Do not collect email addresses, phone numbers, or IP-linked accounts.
- Mention the survey in the Privacy Notice or on the help card ("optional
  anonymous feedback survey").
- Get permission from the barangay before surveying residents at the hall.
- Delete raw survey exports from the server; keep them only in the thesis
  appendix or an offline backup.
