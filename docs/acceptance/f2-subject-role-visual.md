# F2 subject and offering acceptance

Status: executable API role journey added; execution and browser visual acceptance pending.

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
