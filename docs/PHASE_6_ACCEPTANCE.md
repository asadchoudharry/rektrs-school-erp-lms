# Phase 6 acceptance — LMS, live classes and communications

Last updated: 27 August 2026.

Phase 6 is **in progress — source controls and the canonical shared-session
workspace are runtime-verified, while provider, approved-data and authenticated
role/browser acceptance remain pending**. The Laravel/PostgreSQL/Valkey
acceptance harness now executes this source slice successfully. That runtime
result does not prove official provider conformance, object-storage behavior,
approved institution-data reconciliation, device/browser journeys or
production readiness.

The detailed shared-session checkpoint is recorded in
`SHARED_SESSION_LMS_COMMUNICATIONS_ACCEPTANCE.md`.

## Source and connected-workspace evidence

- Twenty-six tenant-owned PostgreSQL tables cover courses, sections, learning
  items, enrollments, assignments, submissions, quizzes, quiz attempts,
  gradebook entries, live providers/sessions/events, discussions and
  communications, plus artifacts, SCORM/xAPI/LTI evidence, moderation events,
  certificates, delivery attempts and realtime events.
- Every tenant-owned table preserves application tenant scope plus PostgreSQL
  forced RLS under the canonical `app.tenant_id` boundary.
- Course creation stores ordered content with a deterministic checksum; course
  publication requires a complete draft and separate authorized publication.
- Assignment submission now serializes the absent idempotency identity and binds
  exact retries to the original learner, assignment, answer evidence and actor.
  Certificate issuance applies the same replay discipline, locks the issuance
  identity and enforces the normalized 16-character minimum before persistence.
- Course enrollment, assignment submission, quiz attempts, live scheduling and
  live attendance use stable replay identities.
- LMS grades use integer basis points from 0 through 10000 with optimistic
  grading versions before gradebook evidence can publish.
- Zoom, Google Meet and BigBlueButton use provider profiles containing secret
  references, never provider secrets.
- Live sessions validate audience, time window, overlap, join policy and
  recording policy.
- Communication campaigns retain content checksum, audience filter, channels,
  consent basis, timezone, quiet hours and separate approval.
- Communication deliveries retain hashed destinations and hashed provider
  message IDs rather than raw addresses or phone numbers.
- SCORM 1.2/2004 imports enforce ZIP type/size, archive-bomb/path-traversal
  evidence, quarantine, deterministic checksums and maker-checker approval.
- xAPI 1.0.3 statements retain pseudonymous actor/object hashes, replay identity,
  checksums and bounded integer scores.
- LTI 1.3 registrations retain only secret references; launches enforce
  verified tools, published courses, nonce uniqueness and bounded expiry.
- Discussion moderation records append-only evidence and prevents authors from
  moderating their own posts.
- Certificate issuance requires a published template/course, published
  gradebook evidence and a different authorized issuer.
- Realtime and channel workers reinitialize tenant context, activate PostgreSQL
  RLS scope, retain retry/receipt evidence and reject stale or mismatched replay.
- OpenAPI, strict TypeScript and Flutter/Dart clients expose the aligned Phase 6
  operations, including role-scoped learning and communication reads.
- Institution, teacher, student and guardian read scopes cover overview,
  courses/curriculum, assessments, gradebook, live sessions and communication
  campaigns with linked-learner and assigned-course restrictions.

## Canonical shared School session

- `/lms` and `/communications` now render the connected learning workspace from
  the already authenticated School session. They do not issue a second access
  token or ask for tenant, institution, campus or academic-session UUIDs.
- Credentials and bearer tokens remain memory-only; no local/session storage or
  IndexedDB persistence is introduced.
- Live learning views load independently with `Promise.allSettled`, so a
  role-denied view fails closed instead of causing rehearsal rows to appear.
- Connected course operations include draft creation, separate publication and
  active-student enrollment through human-readable selectors and generated
  replay identities.
- Connected assessment operations include submission/quiz evidence and
  optimistic-version grade recording using exact integer basis-point transport.
- Connected live-class scheduling uses enabled non-secret provider profile
  references. Provider credentials, raw meeting IDs and join identities stay
  server-side.
- Connected communications create consent-aware scheduled campaigns, hash
  approved content evidence in browser memory, preserve quiet hours and require
  checker decisions without asking for raw destinations.
- Connected trust operations include interoperability package decisions,
  discussion moderation and certificate issuance from published gradebook
  evidence.

## Minimum-disclosure workspace context

`GET /api/v1/lms/workspace-context` executes under `auth:sanctum`,
`tenant.context` and `tenant.access` and returns only the selected active
academic-session metadata plus capability-scoped references required by the
human workspace:

- enabled live-provider profile IDs, provider type, capability labels and
  configuration version;
- published certificate template references;
- enabled and verified LTI tool keys/scopes;
- review-ready interoperability package metadata for current-session courses;
- moderator-visible discussion excerpts without author identifiers; and
- capability booleans for the governed actions.

The document deliberately excludes provider secret references, LTI issuer,
client and endpoint material, storage paths, manifest checksums, discussion
author IDs, raw destinations, provider message IDs and unrelated tenant data.
No RLS bypass or second tenant policy was introduced.

## Checkpoint-63 runtime-hardening evidence

The merged LMS runtime slice passed Source Quality and the full
Laravel/PostgreSQL/Valkey Platform Runtime gate for assignment-submission and
certificate-issuance replay, drift and state integrity. That evidence is
repository-scoped: approved data, object storage, providers and authenticated
browser/device journeys remain external.

## Runtime evidence already established for this checkpoint

The shared-session implementation checkpoint passed the repository Source
Quality gate and the Platform Runtime Laravel/PostgreSQL/Valkey acceptance gate,
including runtime evidence verification and commit-bound evidence preservation.
The final promotion head must pass those same gates again after checkpoint
documentation changes.

This establishes executable source/runtime compatibility only. It does not move
`runtime_qa` to fully accepted in the six-layer Feature Truth because provider,
approved-data, browser/device and role-UAT evidence remain external.

## External Phase 6 gates still required

Phase 6 cannot be marked operationally complete until all of these pass:

1. Reconcile approved sanitized institution/Smart School data and prove rollback
   for courses, lessons, enrollments, assessments, gradebook, live classes,
   interoperability, discussion, certificate and communication records.
2. Execute authenticated admin/teacher/student/guardian browser journeys,
   including denied/empty/conflict/replay/concurrency states.
3. Bind official Zoom, Google Meet and BigBlueButton sandbox credentials through
   secret references and retain provider conformance evidence.
4. Bind tenant-isolated object storage for course content, assignment artifacts,
   SCORM packages, certificates and recordings with malware scanning, signed
   access, expiry and retention deletion.
5. Execute official SCORM conformance, xAPI/LRS and LTI 1.3 OIDC/JWT/JWKS
   fixtures, including malformed archives, nonce replay and concurrency.
6. Execute discussion moderation/reporting/retention and certificate issue,
   verification, revocation and renderer-failure journeys.
7. Bind realtime notifications plus email/SMS/WhatsApp/push delivery adapters
   with provider sandbox receipts, consent, quiet hours, retries and expiry.
8. Run adversarial cross-tenant HTTP/model/queue/cache/event/export tests plus
   concurrent duplicate submissions, quiz attempts, provider events and
   campaign decisions with forced RLS.
9. Complete security, performance and accessibility acceptance for the role
   workspace and provider/worker boundaries.
10. Resolve all blocking review items, prove backup/restore and include Phase 6
    in the separately approved production cutover gate.

## Security boundaries

- Course content and artifacts are referenced through tenant-isolated storage
  identity and checksum; the browser workspace does not expose a public upload
  path or raw storage reference.
- Learner artifact upload and quiz-engine scoring remain behind the tenant
  object-storage/assessment-engine adapter boundary; learners are not asked for
  storage paths, evidence hashes or self-awarded scores.
- xAPI ingestion and LTI launch nonce/JWT/evidence fields remain protocol-adapter
  responsibilities rather than manual operator forms.
- Raw meeting IDs, join links, recording URLs, phone numbers, email addresses
  and provider message IDs are excluded from the connected UI boundary.
- Content, score, attendance, moderation, certificate and communication history
  remains append/version oriented evidence.
- AI may assist future learning workflows but cannot publish courses, grades,
  certificates or communications without authorized human action.

Production posture remains **NO-GO** until the external gates above and the
integrated release gates pass.
