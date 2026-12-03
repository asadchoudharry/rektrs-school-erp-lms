# A1 slice 3 — academic evidence

G02 and G06 require expected_academic_metrics in signed manifests. Independent
SQL checks subject/timetable scope, attendance buckets, correction maker-checker,
marks basis points and grade bands, and publication approval. Positive fixture
counts prevent empty journeys passing. The same query runs on restored data.
No mutation, legacy import, or UI change. J08–J14 persisted evidence only:
real-role writes, invalid offering HTTP 422, historical eligibility and browser
UAT still require external evidence. Expected totals must be independently
recorded, not copied from SQL output. Dedicated synthetic pilot tenant only.
References: staging planning build plan section 2, PreSkool students.html and
student-attendance.html. Existing G02/G06 manifests need updating.
Node: node --test scripts/acceptance/academic.test.mjs
Pest: AcceptanceAcademicReconciliationTest.php (empty SQL smoke, not UAT).
No local gate or CI rerun per supervisor instruction.
