# F2 subject and offering acceptance

Status: supervisor-confirmed API role and cross-tenant regression gate PASS (staging bddc423, Pest 468 passed / 3,354 assertions); browser acceptance pending.

Run the canonical platform gate, including SubjectOfferingRoleJourneyTest.php. The journey uses a fresh synthetic tenant, an institution administrator and a separate authenticated read-only academic member. It checks empty registers, native subject/offering creation, timetable and exam linkage, reader visibility, forbidden writes and unchanged row counts.

## Browser acceptance (supervisor runtime)

Use the approved PreSkool preview referenced in docs/design-reference/INDEX.md, comparing class-subject.html, class-time-table.html, exam-types.html and the matching form/table controls. Do not substitute a new design. Capture the actual authenticated Next.js workspace and vendor counterpart at desktop and narrow viewport, with no personal data in screenshots.

- Administrator: empty subject register; create subject; choose section and subject, set optional credits; create offering; edit and cancel; confirm deletion only for unused offering.
- Timetable: select existing offering by class/section/subject; schedule valid period; verify row and conflict feedback.
- Exam: select two distinct offerings; set separate titles and marks; reject invalid marks; save and verify assessments.
- Read-only member: readable rows, no write controls; direct unauthorized requests return 403.
- Keyboard: tab order, select controls, focus, validation feedback, confirmation and cancellation.
- Capture loading, empty, populated, 422 and permission-denied states; verify no clipping or horizontal page overflow.
- Record exact release digest, role, viewport, screenshot paths, vendor comparison findings and PASS/FAIL per scenario. Never record tokens or passwords.

No browser screenshot or visual parity result is claimed by this commit. Authenticated browser and actual PreSkool parity remain external gates.


## Executable browser capture

Run `node scripts/acceptance/f2-browser.mjs` on an existing Playwright-enabled QA host. Supply F2_QA_BASE_URL, F2_QA_RELEASE_DIGEST, F2_QA_SYNTHETIC_TENANT=yes, F2_QA_SUBJECT_CODE (an existing synthetic subject), F2_QA_PRESKOOL_URL (approved vendor preview), F2_QA_OUTPUT_DIR, F2_QA_ADMIN_EMAIL/PASSWORD/MFA and F2_QA_READER_EMAIL/PASSWORD/MFA via secure environment variables. If context discovery returns multiple choices, set F2_QA_TENANT_NAME, F2_QA_INSTITUTION_NAME, F2_QA_CAMPUS_NAME and F2_QA_SESSION_NAME to exact authorized display names; set F2_QA_SECTION_NAME when the selected campus has multiple sections. Set F2_QA_TIMETABLE_WEEKDAY (1–7), F2_QA_TIMETABLE_STARTS_AT and F2_QA_TIMETABLE_ENDS_AT to a confirmed unused synthetic-section slot. The runner deliberately does not guess a slot or silently choose among multiple contexts. Use separate accounts with exactly one unambiguous authorized synthetic context. Reader requires academic structure, timetable and exam read permissions only. No production data, credentials in source, or new paid dependency. The capture requires explicit display-name selection when a user has multiple authorized contexts. It creates synthetic subjects and offerings, edits credits, deletes an unused offering, schedules a timetable entry, creates a multi-offering exam, verifies a separate read-only member, and captures PreSkool references. It rejects non-synthetic tenants and checks horizontal page overflow. It does not certify visual equivalence; a human reviewer must compare the paired captures and record the decision. No acceptance claim until those checks are recorded.

## Branch-only test evidence

The F2 acceptance gate runs on relevant pushes to chatgpt/f2-subjects only, with a 25-minute cap, read-only repository permissions and disposable PostgreSQL/Valkey services. It runs focused Node regression and the existing Laravel test image's Pint, Larastan and full Pest suite separately. It does not replace canonical runtime acceptance or run authenticated browser tests. Retain the commit-bound job logs; report actual results only.
