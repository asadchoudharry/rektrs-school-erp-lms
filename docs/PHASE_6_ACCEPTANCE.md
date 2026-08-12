# Phase 6 acceptance — LMS, live classes and communications

Last updated: 8 August 2026.

Phase 6 is **in progress — source controls are implemented and executable runtime acceptance is pending**. This checkpoint
completes the bounded learning-delivery source slice, including interoperability,
discussion moderation, certificate trust, channel/realtime workers and
tenant-isolated artifacts. It does not claim that Laravel, PostgreSQL, queues,
object storage or external providers have executed in this environment.

## Source-complete evidence

- Twenty-six tenant-owned PostgreSQL tables cover courses, sections, learning
  items, enrollments, assignments, submissions, quizzes, quiz attempts,
  gradebook entries, live providers/sessions/events, discussions and
  communications, plus artifacts, SCORM/xAPI/LTI evidence, moderation events,
  certificates, delivery attempts and realtime events.
- Every new table has application tenant scope plus PostgreSQL `ENABLE ROW LEVEL
  SECURITY`, `FORCE ROW LEVEL SECURITY` and `app.tenant_id` policies.
- Course creation stores ordered content with a deterministic checksum.
- Course publication requires a complete draft and a different authorized
  publisher.
- Course enrollment, assignment submission, quiz attempts, live scheduling and
  live attendance use stable replay identities.
- LMS grades use integer basis points from 0 through 10000 and optimistic
  grading versions before a gradebook entry can publish.
- Zoom, Google Meet and BigBlueButton use provider profiles containing secret
  references, never provider secrets.
- Live sessions validate audience, time window, overlap, join policy and
  recording policy.
- Communication campaigns retain content checksum, audience filter, channels,
  consent basis, timezone, quiet hours and separate approval.
- Communication deliveries retain hashed destinations and hashed provider
  message IDs instead of raw addresses or phone numbers.
- SCORM 1.2 and 2004 imports enforce ZIP type/size, archive bomb/path traversal
  evidence, quarantine, deterministic checksums and maker-checker approval.
- xAPI 1.0.3 statements retain pseudonymous actor/object hashes, replay identity,
  checksums and bounded integer scores.
- LTI 1.3 tool registrations retain only a secret reference; launches enforce
  verified tools, published courses, OIDC-era nonce uniqueness and five-minute
  expiry.
- Discussion moderation records append-only evidence, reason codes and prevents
  authors from moderating their own posts.
- Certificate issuance requires a published template/course, published
  gradebook evidence and a different issuer. Verification hashes remain
  separate from tenant-isolated rendered artifacts.
- Realtime and channel workers reinitialize tenant context, set PostgreSQL RLS
  context, retain retry/receipt evidence and expire stale events. Approved
  campaigns first resolve hashed audiences, cannot bypass their approved
  schedule, then select a channel-specific adapter through a registry.
- Live attendance, SCORM package, xAPI statement, LTI launch, certificate and
  realtime replay identities reject mismatched session, learner, manifest,
  nonce, checksum or payload evidence instead of silently accepting the replay.
- OpenAPI, strict TypeScript and Flutter/Dart client snapshots expose the same
  twenty-three Phase 6 operations, including six role-scoped reads.
- Institution, teacher, student and guardian read scopes now cover learning
  overview, courses/curriculum, assignments/submissions/quizzes, gradebook,
  live sessions and communication campaigns. Portal scopes resolve only linked
  learners; teacher scopes resolve only assigned courses and sections.
- The web workspace can authenticate directly to Laravel using an in-memory
  token, load the six authorized views and execute course publication,
  versioned grading and campaign approval without substituting rehearsal rows
  when a view is denied or empty.
- A deterministic sanitized reconciliation tool detects orphan learning
  records, duplicate event identities, invalid basis-point scores, broken
  checksums and communication-governance gaps.
- The deterministic reconciliation now also checks package/artifact parents,
  xAPI/LTI identities, moderation/certificate checksums, tenant artifact paths,
  delivery attempts and realtime audience/expiry governance.
- The interactive Learning Operations workspace exposes course publication,
  cohort enrollment, grading, gradebook preparation, live scheduling,
  attendance evidence, campaign approval, interoperability, moderation,
  certificates and worker receipts.

## Pending PostgreSQL/Pest/RLS and provider acceptance

Phase 6 cannot be marked complete until all of these gates pass:

1. Execute the migration on supported PostgreSQL and prove rollback.
2. Run Pest journeys for course publication, enrollment, assignment grading,
   quiz attempts, live scheduling, provider events and communication approval.
3. Run adversarial cross-tenant HTTP, model, queue, cache, event and export
   tests with PostgreSQL RLS forced.
4. Verify concurrent duplicate submissions, quiz attempts, provider events and
   campaign approvals.
5. Bind official Zoom, Google Meet and BigBlueButton sandbox credentials through
   secret references and retain signed/raw provider fixtures.
6. Execute official SCORM conformance, xAPI/LRS and LTI 1.3 OIDC/JWT/JWKS
   fixtures, including malformed archives, nonce replay and concurrency.
7. Execute discussion moderation/reporting/retention journeys and certificate
   issue, verification, revocation and renderer failure journeys.
8. Bind realtime notifications and email/SMS/WhatsApp/push delivery adapters,
   including provider sandbox receipts, consent, quiet hours, retries and
   expiry.
9. Bind tenant-isolated object storage for content, assignment artifacts,
   certificates and recordings, with malware scanning, signed access and
   retention deletion.
10. Rehearse an approved sanitized Smart School database and reconcile every
    course, lesson, enrollment, assignment, quiz, provider session, attendance
    event, interoperability artifact, discussion, certificate and communication
    record.
11. Resolve all blocking review items and prove rollback before the phase can be
    marked complete.

## Security boundaries

- Course content and artifacts are referenced by tenant-isolated storage
  identity and checksum; this source slice does not expose a public upload path.
- Raw meeting IDs, join links, recording URLs, phone numbers, email addresses
  and provider message IDs are not accepted by the migration rehearsal.
- Content, assessment scores, attendance and communication history are
  append-oriented evidence; corrections create new versions or events.
- AI can suggest content or rubric evidence in a future phase, but cannot
  publish courses, grades, certificates or communications without authorized
  human action.

## Remaining acceptance evidence

- Laravel/PostgreSQL/Redis/queue execution and adversarial RLS tests
- Official provider and interoperability conformance fixtures
- Bound tenant-isolated object storage, malware scanning and signed expiry
- Real channel adapters and provider delivery receipts
- Certificate renderer, public verification and revocation execution
- Approved sanitized production-data reconciliation and rollback proof
