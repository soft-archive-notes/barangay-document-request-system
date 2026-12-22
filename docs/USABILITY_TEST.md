# Usability Test — Low Digital Literacy (Phase 3)

Goal: check that ~5 residents (include seniors and first-time smartphone users)
can request a document and track it with little or no help.

No database changes or deployment needed to run this test. Use the live site
or a local copy with sample data.

## Participants (target 5)

- [ ] 2–3 residents with low digital literacy / first-time smartphone users
- [ ] 1 senior resident (60+)
- [ ] 1 resident who usually asks someone else for help
- [ ] Optional: 1 returning resident (to test "Reuse my previous details")

## Tasks (do not help unless they are stuck for more than 2 minutes)

1. **Request a Barangay Clearance** for employment.
   - Expected: pick the right document, fill the 3 steps, submit, see the
     reference number, copy it or print/save the claim stub.
2. **Find the status of the request later.**
   - Expected: open Track a Request, enter the reference number + last name,
     understand the status.
3. **Turn on "Remember on this device", then clear it with "Forget saved data".**
   - Expected: understand the shared-device warning and find the Forget button.
4. **Optional: save details and reuse them for a second request.**
   - Expected: understand the opt-in checkbox and the "Clear saved details" button.
5. **Optional: use the "Which document do I need?" helper.**
   - Expected: pick a document from a plain-language situation.

## What to observe (tick where they get stuck)

- [ ] Cannot find the request form / Start button
- [ ] Confused by document names (Indigency, Cedula, Good Moral, Jobseeker)
- [ ] Confused by a field label or hint (name, birthdate, address, purpose)
- [ ] Birthdate picker problem
- [ ] Cannot move between steps / loses answers when going Back
- [ ] Does not understand an error message
- [ ] Cannot find or save the reference number
- [ ] Cannot copy / print the claim stub
- [ ] Cannot find Track a Request
- [ ] Does not understand the status message
- [ ] Did not notice the language or text-size controls
- [ ] Concerned about privacy on a shared phone

Record for each participant: time on task, number of hints needed, and whether
they completed the task without help.

## Short feedback form (Filipino / English)

1. Madali ba para sa iyo gamitin ang website? / Was the website easy to use?
   - [ ] Oo / Yes
   - [ ] Medyo / Somewhat
   - [ ] Hindi / No
   Comments: ________________________________________________
2. Nahanap mo ba agad ang dokumentong kailangan mo? / Did you find the document you needed quickly?
   - [ ] Oo / Yes
   - [ ] Hindi / No
3. Nakuha at naitago mo ba ang reference number? / Were you able to get and save the reference number?
   - [ ] Oo / Yes
   - [ ] Hindi / No
4. Ano ang pinakamahirap na bahagi? / What was the hardest part?
   __________________________________________________________
5. Ano ang gusto mong baguhin? / What would you change?
   __________________________________________________________

## After the test

- List the top 3 friction points:

  1. ________________________________________________________
  2. ________________________________________________________
  3. ________________________________________________________

- Fix the top 3, re-run `php tests/unit.php`, and check the manual phone/desktop
  checklist (320px width, Android Chrome, keyboard, screen reader labels,
  contrast, 200% zoom, slow connection).
- Then port the proven Phase 1 + Phase 2 patterns to the clearance-only
  capstone branch (`~/barangay-capstone-clearance`, branch `capstone-clearance`).
