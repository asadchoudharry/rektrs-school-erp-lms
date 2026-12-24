# M4 Digital ID role journey — candidate evidence

- Baseline: cb3d4163ed45e8ab2f3b813976a3ded450e84064 (staging).
- Student and staff: approved label/PDF template metadata, dedicated issue and QR release permissions, separately authorized QR verification, separately authorized print.
- QR verification is authenticated, institution/tenant scoped, returns only a boolean, and rejects invalid, unreleased, expired, replaced or inactive-subject credentials.
- Pest journey tests use synthetic records and change the actual tenant membership permissions between operations. They assert template selection, no QR in issue response, released QR verification, denied cross-permission actions, queued render and invalidation after replacement.
- Evidence boundary: these are backend permission journeys, not a browser or distinct-user UAT. The existing document center queues render metadata; actual designed card/PDF generation and physical printing remain unproven.
- Execution: canonical Pint/Larastan/Pest not executed in this environment; supervisor gate required. No PASS is claimed.
