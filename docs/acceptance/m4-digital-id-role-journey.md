# M4 Digital ID role journey — candidate evidence

- Baseline: cb3d4163ed45e8ab2f3b813976a3ded450e84064 (staging).
- Student and staff: approved label/PDF template metadata, dedicated issue and QR release permissions, separately authorized QR verification, separately authorized print.
- QR verification is authenticated, institution/tenant scoped, returns only a boolean, and rejects invalid, unreleased, expired, replaced or inactive-subject credentials.
- Pest journey tests use synthetic records and change the actual tenant membership permissions between operations. They assert template selection, no QR in issue response, released QR verification, denied cross-permission actions, queued render and invalidation after replacement.
- Evidence boundary: these are backend permission journeys, not a browser or distinct-user UAT. The existing document center queues render metadata; actual designed card/PDF generation and physical printing remain unproven.
- Execution: canonical Pint/Larastan/Pest not executed in this environment; supervisor gate required. No PASS is claimed.

## Workspace and print-view candidate — chatgpt/m4-digital-id

- Route is mounted under the authenticated school shell; student and staff registers are separately permission-gated. Selection uses active school subjects and approved templates, with no generated sample data.
- Paginated card rows disclose subject labels, status and release timestamp, not QR secrets. Issuance, release, verification and single/bulk print use the existing Laravel endpoints. Exact in-session keys are reused for retries and batch status refreshes.
- The protected print-view endpoint is requested with the school session headers; only its embedded PDF is extracted. The UI uses a revocable object URL, never injects server HTML, and does not put credentials into URLs or local storage.
- Targeted Node runtime/source regressions: 6 passed locally. Laravel/Pint/Larastan, full repository build, mounted browser and canonical runtime gate are NOT RUN in this checkout-less environment. PNG/logo owner dependency remains excluded. No operational/UAT acceptance is claimed.

## Cycle 1016 — executable mounted workspace and fresh-tenant acceptance

Base `a36cd85042af9f598a9d16ebf088432a7ee24f80` was supervisor-gate GREEN. This candidate is on `chatgpt/m4-digital-id`; no deployment or new acceptance is implied by that earlier gate.

### Local, repeatable checks

Run from the repository root with its locked Node dependencies. The browser runner requires Python 3 with Playwright and an installed Chromium browser (or set `M4_CHROMIUM_EXECUTABLE` to a trusted local executable). It binds only loopback, builds the actual React workspace in a temporary directory, serves test-only synthetic responses, and deletes its bundle afterward. It does not touch real school data or a live environment.

```sh
node --test tests/school-digital-id-workspace.test.mjs
npm run test:m4-browser -- --build-only
npm run test:m4-browser
```

The mounted journeys cover fresh empty state, student/staff selection, lost issue response and exact replay, release and verify, queue/status replay, quarantine denial, PDF download byte equality, bulk status replay, read-only and denied roles, and stale/sensitive state on school change. The browser fixture uses synthetic HTTP responses; it is not a deployed route/login or a real Laravel integration test.

The real Laravel day-one acceptance extends native self-service provisioning, owner claim/MFA, academic setup and first student enrollment with native staff creation/activation. It checks initially empty ID registers, distinct document maker/checker, approved-template selection, issuance and exact replay, first QR release, verification, queued rendering, quarantine, governed approval, protected PDF download/print view, bulk replay, replacement invalidation and zero legacy-import rows. Execute only against an isolated disposable test database using the repository's ordinary PHP/PostgreSQL/Valkey test configuration (never a live tenant or production database):

```sh
cd apps/platform
php artisan test tests/Feature/FreshSchoolDayOneAcceptanceTest.php
php artisan test tests/Feature/StudentDigitalIdCardsTest.php tests/Feature/StaffDigitalIdCardsTest.php tests/Feature/DigitalIdDownloadHttpTest.php
```

The extended test invokes the actual render job implementation within the test transaction; the canonical runtime gate remains responsible for real queue/worker and PostgreSQL/RLS acceptance. SMTP is faked in the day-one test, and no physical device is invoked.

### Owner physical print evidence (external, not required to author code)

On an approved disposable fresh tenant, with the deployed commit and required authorized roles confirmed, create a synthetic student and active staff record through the normal workspace. Choose approved PDF templates, issue and release cards, queue single and bulk prints, confirm the quarantined PDF cannot be opened, have a separate authorized document approver release the render, and open the protected print view. Download the PDF and compute its SHA-256 locally. The PDF format is the existing renderer's single-page card; print at actual size (100%, no fit-to-page), using the approved card stock/printer. Verify legibility and scan the printed QR through the authenticated verifier; replace the card and verify that the old printed credential no longer validates. Repeat for staff.

Retain only the commit SHA, date, synthetic fixture classification, browser/device and printer type, PDF SHA-256, student/staff and single/bulk outcome, and owner sign-off through the existing UAT evidence process. Do not commit PDFs, screenshots with identity/QR details, tokens, secret values or real student/staff records. PNG/logo artwork remains owner-blocked and outside this cycle.

### Executed evidence (candidate)

- Node targeted tests: 7 PASS, 0 FAIL.
- Actual Vite fixture bundle: PASS; targeted ESLint and Python journey syntax compile: PASS.
- Browser journey: NOT RUN — executable missing; official browser download returned HTTP 403. The runner exited nonzero before any browser test executed.
- Laravel fresh-tenant acceptance/Pint/Larastan/full canonical runtime: NOT RUN — PHP/Docker are absent in this environment.
- Deployed browser, real owner UAT and physical print: NOT RUN (supervisor/owner environment). No operational acceptance is claimed.
