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
