# Shared-session LMS + communications acceptance

Date: 27 August 2026.

## Accepted source/runtime boundary

Canonical `/lms` and `/communications` now render `SchoolLmsCommunicationsWorkspace` from the existing authenticated School session. They do not issue a second access token, persist credentials/tokens in browser storage or ask the operator for tenant, institution, campus, academic-session or provider-profile UUIDs.

The workspace uses the typed LMS/communications client plus the shared SIS client for authorized human-readable student and portal context. Live course, assessment, gradebook, live-class and communication reads load independently so denied role views fail closed without substituting rehearsal rows.

A new authenticated `GET /api/v1/lms/workspace-context` endpoint runs under `auth:sanctum`, `tenant.context` and `tenant.access`. It returns only the current academic-session metadata and capability-scoped non-secret references needed by the connected UI: enabled live-provider profiles, published certificate templates, enabled/verified LTI tool references, review-ready interoperability packages and moderator-visible discussion posts.

The workspace-context response deliberately excludes provider secret references, LTI issuer/client/endpoint material, storage paths, manifest hashes, author IDs, raw destinations, provider message IDs and unrelated tenant data. Existing forced PostgreSQL RLS remains authoritative; no bypass or second tenant policy is introduced.

Connected actions now include course draft creation, separate course publication, active-student enrollment with replay identity, optimistic-version grading, live-class scheduling against an enabled non-secret provider reference, communication campaign creation with in-memory SHA-256 content evidence, campaign maker-checker decisions, interoperability package decisions, discussion moderation evidence and certificate issuance from published gradebook evidence.

Learner assignment artifacts and quiz-engine scoring remain behind the tenant object-storage / assessment-engine boundary. The UI intentionally does not ask learners for storage paths, raw hashes or self-awarded scores. SCORM upload, xAPI ingestion, LTI launches, realtime events and channel-provider delivery stay adapter/worker boundaries until official provider and storage fixtures are bound.

## Automated acceptance

The feature branch requires both Source Quality and Platform Runtime because it changes Vinext source and Laravel routing/query source. The implementation checkpoint passed lint, build/source tests, Dokploy Compose validation and the Laravel/PostgreSQL/Valkey runtime acceptance gate before this documentation checkpoint. Final promotion requires the same gates to pass again on the exact documentation-inclusive head.

Backend feature coverage asserts active academic context, capability typing and minimum disclosure for provider, certificate, LTI, interoperability and moderation options. Source-contract coverage asserts shared-session routing, no second authentication path, no browser persistence, live typed-client commands, optimistic grading versions, generated replay identities, provider pickers, consent/quiet-hours governance, SHA-256 evidence generation, extension maker-checker actions, responsive styling and reduced-motion handling.

## External gates still required

This checkpoint is not production acceptance. The following remain mandatory: approved institution-data reconciliation, official Zoom/Google Meet/BigBlueButton provider fixtures, tenant-isolated object storage and malware scanning, SCORM/xAPI/LTI conformance fixtures, real communication-channel adapters and receipts, authenticated student/guardian/teacher/admin browser UAT, Flutter/device acceptance, security/performance/accessibility acceptance, backup/restore proof and separately approved production cutover.

Production posture remains **NO-GO** until those gates pass.