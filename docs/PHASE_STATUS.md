# Phase delivery status

Last updated: 3 December 2026.

**Update 2026-12-03 (Lane 1 foundation check).** The checkpoints 73–75
code is landed on the `staging` branch (tip
`e46c5e2250ceac5c55d8e56e819d9f6a8c581d17`, 2026-10-13). The canonical
local test gate executed end-to-end on 2026-12-03: Pint PASS, Larastan no
errors, **144 tests / 1,276 assertions — 143 passed, 1 failed**
(`FreshSchoolOwnerClaimTest`, 429 vs expected 422, deterministic in
isolation). Phase 1B's remaining gate is unchanged in kind: a
verifier-approved `scripts/runtime-acceptance.sh` run in the Docker-capable
runner, plus disposition of the one failing test.

Production release state: **NO-GO**. Seven external acceptance-gate groups
remain open: integrated runtime, approved production data, providers/devices,
mobile devices and stores, security/performance/accessibility, backup/restore,
and authenticated UAT/cutover. No completion percentage is inferred from
source coverage. Every gate remains fail-closed until its stated evidence
exists.

| Phase | Deliverable | Status | Completed evidence | Remaining / acceptance gate |
| --- | --- | --- | --- | --- |
| 0 | Evidence, parity and architecture | **Complete for authorized sources and add-on target mapping** | Core 7.2, 196 tables, 2,848 combined actions, Waveor, 11 add-ons, Flutter/mobile, roles, reports, licenses and redacted secrets audited; all 11 add-ons now have target-native compatibility and activation decisions | Runtime behavior and production-data reconciliation remain Phase 10 evidence |
| 1A | Product shell and design system | **Complete** | Responsive shell, 23 domains, 250+ capabilities, role preview, RTL-ready tokens and delivery center | Move approved primitives into the executable Inertia application |
| 1B | Laravel 13 modular-monolith foundation | **In progress — hardened runtime and authentication contracts prepared** | Locked Composer/npm graphs; Laravel 13.23 boot; complete runtime configuration; pinned PHP/PostgreSQL/Valkey containers; non-superuser `NOBYPASSRLS` role; canonical forced-RLS migration; shared HTTP/queue tenant scope; one-time secret-safe first-owner bootstrap; encrypted replay-safe TOTP; expiring/revocable Sanctum tokens; tenant-bound membership abilities; generic lockout and append-only authentication evidence; membership/support-bound tenant routes with token-bound invitation and MFA entry; sensitive domain permissions resolved from selected membership; adversarial Tenant A actor → Tenant B header rejection; exact migration hash and tenant-table manifests; persistent FrankenPHP app, worker and scheduler probes; isolated compose lifecycle; last-migration rollback/reapply; 90-day commit/run/checksum-bound evidence; adversarial promotion verifier | Execute `scripts/runtime-acceptance.sh` in a clean Docker-capable runner and preserve a verifier-approved green bootstrap/login/MFA/lockout/revocation run, migration, Pint, PHPStan-with-baseline, Pest, exact forced-RLS inventory, persistent Valkey worker/app/scheduler and rollback/reapply record |
| 2A | SaaS platform-owner control interface | **Complete interface** | Institutions, plans/billing, entitlements, operations, security/audit, guardrails, a unified Workflow Center, governed Integration/API/Webhook Center, Configuration/Master Data/Numbering Center and cross-module Data Quality Center | Connect every action to accepted Laravel services |
| 2B | Waveor source parity and adaptation | **Source complete** | 13 capability decisions from Waveor 3.0.6; no framework downgrade | Runtime billing, support-session and provider tests |
| 2C | Tenancy, onboarding, identity, authorization, SaaS billing, entitlements, operations, security, privacy and tenant data lifecycle backend | **In progress — planned control-plane source slices implemented; runtime acceptance pending** | Fail-closed onboarding; hashed identity/MFA/roles/domains/support; immutable billing; versioned entitlements; server-derived operations truth; governed incidents/runbooks/restores; security/privacy policy and evidence; regional retention; scoped legal holds; pseudonymous rights requests; expiring exports; reversible offboarding; dual-controlled provider destruction receipts; 32-row/16-control lifecycle reconciliation; OpenAPI and typed web/Flutter clients | Execute migrations/Pest/adversarial RLS and concurrency tests; bind production identity, billing, enforcement, telemetry, Valkey, regional storage/KMS/HSM, export/deletion, DLP/scanners, legal/audit and backup/restore providers; enforce decisions on every path; import and reconcile approved data; obtain authenticated activation, privacy, security and operations approvals |
| 3 | Academic foundation and SIS | **In progress — first complete source-connected SIS vertical; runtime acceptance pending** | Academic sessions/programs/classes/sections/subjects; connected institution structure reads and capacity totals; connected student directory, enrollment, corrections, household/duplicate governance and all five lifecycle commands; exact-replay forced-RLS student/guardian portal identities and minimum-disclosure self view; durable enrollment/lifecycle receipts, server numbers, identity and roll locks, stale-version guards and terminal graduation; normalized households/guardians/students; versioned enrollments; fail-closed year-end readiness; one pseudonymous decision per learner; balanced fee carry-forward; resumable execution chunks; exact 19-row/18-control rollover reconciliation; dual-controlled rollback; OpenAPI; TypeScript/Dart clients; connected SIS and interactive rollover workspaces | Execute the connected vertical on PostgreSQL/Pest/RLS/queues including direct-enrollment/admission-conversion cross-path, portal-scope, lifecycle replay/stale-version/roll/same-student concurrency and browser-origin attacks; provision approved portal identities; import approved sanitized production data; run crash-resume/rollback attacks; reconcile every student, result, fee, timetable, transport and hostel relation; obtain authenticated approvals |
| 4 | Curriculum, attendance, timetable, exams and reports | **In progress — teacher/admin source-connected vertical and curriculum-quality slice complete** | Versioned frameworks/outcomes; approved curriculum maps and units; governed lesson plans/resources; teaching/homework evidence; independent observations; bounded coverage recovery; session-safe annual calendar; 58-row/22-control curriculum reconciliation; learner/staff registers; QR/offline identity; timetable/substitution; exams/results; five role-scoped operational reads; connected attendance/timetable/result/report commands; governed document output; OpenAPI; typed TypeScript/Dart clients; interactive workspaces | Execute PostgreSQL/Pest/RLS/queues; import approved Lesson Plan/Annual Calendar and academic data; bind curriculum authority, resource scanning/storage and production renderers; run plan/map/replay/device/concurrency tests and authenticated academic UAT |
| 5 | Admissions, fees, finance and payments | **In progress — source completion slice hardened** | Governed admissions with advisory-serialized request and active-identity locks, exact payload replay, fail-closed legacy keys, institution-scoped reference locks and server-allocated application numbers; atomic accepted-application conversion with persisted DOB, generic-transition bypass prevention, scoped session/section locks, server student/household/family-account numbers, unambiguous sibling household/account reuse, one durable replay receipt and all-or-nothing student/enrollment/finance-account evidence; explicit advisory-serialized fee-plan stage/publish, server-bound maker, exact payload fingerprint and independent publisher; tenant/institution/household/published-plan locked invoice references; exact-replay-only invoice and payment idempotency; server-allocated institution invoice/receipt numbers; deterministic scoped payment locks and overflow-safe integer totals; strict OpenAPI/TypeScript/Dart parity; versioned assignments; family accounts; immutable debit/credit ledger; concessions/refunds; five-provider adapter catalog; checksummed receipts; consent-aware reminders; accounting close; expiring exports; deterministic reconciliation; interactive workspace | Execute PostgreSQL/Pest/RLS/queues including committed admission submit/conversion, invoice and payment maker-checker, foreign-reference, duplicate, replay-drift, legacy-key, single-number, single-student/enrollment/account, sibling-reuse, single-balance and single-ledger features; bind official provider sandbox fixtures and receipt/export renderers; run concurrent admission/conversion/invoice/payment attacks, tax, object-storage isolation, close-period and approved production-data reconciliation |
| 6 | LMS, live class and communications | **In progress — role-scoped source-connected vertical complete; runtime acceptance pending** | Versioned course/content graph; idempotent enrollment, assignment and quiz attempts; fixed-point gradebook; live-provider sessions/events; consent-aware campaigns; SCORM package quarantine/approval; xAPI and LTI 1.3 evidence; discussion moderation; verifiable certificates; realtime/channel workers; six institution/teacher/student/guardian-scoped reads; in-memory connected web adapter with course publication, grading and campaign approval; verified child-scoped family authority; SLA requests; collision-safe appointments; versioned consent; independent complaints/appeals; acknowledgement-bound resolutions; 50-row/20-control family reconciliation; tenant artifact boundaries; deterministic reconciliation; OpenAPI; typed clients | Execute PostgreSQL/Pest/RLS/queues; complete connected create/enroll/submit/live-session forms; bind official live/interoperability/channel/identity sandboxes, object storage, malware scanning and certificate renderer; run replay/concurrency/SLA/appointment/retention tests; import and reconcile approved sanitized production data and guardian relationships; obtain authenticated family/staff UAT |
| 7 | Operational modules | **In progress — HR/operations source-connected vertical plus safety controls complete** | Employee/recruitment/leave/benefits; maker-checker payroll and bank exports; library circulation/reservations/fines; boarding/GPS/vehicle maintenance; hostel allocation/leave/welfare/meals; inventory/procurement/assets; visitors/service desk; seven role-scoped minimum-disclosure reads; connected role screens and authorized decisions; Student Wellbeing, Safeguarding & Behaviour Center with consent-bound care and 44-row/19-control reconciliation; Campus Safety, Emergency Response & Reunification Center with versioned plans, balanced drills, monotonic incident command, exact accountability, snapshot-bound missing-person escalation, guardian-authority releases, separately approved public updates, after-action closure and 52-row/21-control campus-safety reconciliation; tenant RLS; OpenAPI and typed clients | Execute PostgreSQL/Pest/RLS/queues; bind devices/bank/export/storage, clinical referral, official emergency-channel and authority providers; run concurrency/retention/emergency-override/restricted-disclosure/device-replay/accountability/reunification drills, obtain safeguarding, medical and emergency-authority approval, and reconcile approved production data |
| 8 | Analytics, AI and extensions | **In progress — source completion plus career/alumni slice complete** | Versioned metrics/lineage; explainable advisory signals; consent-aware role/locale AI; OpenAI Responses with moderation, strict schemas and `store=false`; aggregate retrieval; budgets/circuit breaker; adversarial promotion suites; signed extensions; verifiable credentials; country/specialist packs; private learner portfolios; verified evidence; expiring publication; fair opportunities; monotonic applications; provider-evidenced placements; graduation-evidenced alumni identity; safeguarded mentorship; 56-row/22-control career reconciliation; tenant RLS; OpenAPI; typed clients; interactive workspaces | Execute PostgreSQL/Pest/RLS/queues; bind approved BI/retrieval/OpenAI, credential, employer/alumni identity and channel fixtures plus ZDR where required; run prompt-injection, bias/drift, portfolio/application/placement concurrency, consent/expiry and extension-sandbox tests; import and reconcile approved analytics, Student CV and alumni data; obtain authenticated UAT |
| 9 | Flutter rebuild | **In progress — source completion slice complete** | Clean Flutter/Dart app; 89/89 journey register; student/guardian/teacher role shells; device trust/revocation; Keychain/Keystore/biometric/attestation seams; monotonic sync and bounded background jobs; consent-aware push; server-trusted deep links; media quarantine; English/Urdu/Arabic/RTL accessibility profiles; release-evidence gates; OpenAPI/TypeScript/Dart parity; 27-row/12-control reconciliation; interactive mobile command center | Execute Flutter/device runtime; bind real Keychain/Keystore, attestation, encrypted local DB, FCM/APNs, domain/payment/provider and media-scan fixtures; run degraded-network, conflict, accessibility, RTL, signing/store and approved production-data reconciliation |
| 10 | Migration, hardening and release | **In progress — all planned source control centers complete, including authorized add-on compatibility and activation** | Signed import/document templates; frozen snapshots; resumable imports/rollovers; version-safe cross-module workflows; provider/configuration/data-contract/add-on versioning; secret references; stable master data; atomic numbering; drift quarantine; steward-owned exceptions; duplicate review; reversible remediation; exact rollback/reconciliation evidence; 40-row/16-control import, 36-row/15-control document, 19-row/18-control rollover, 34-row/16-control workflow, 42-row/17-control integration, 46-row/18-control configuration, 48-row/20-control data-quality and **64-row/24-control add-on reconciliation** rehearsals; release governance, restore, UAT, cutover and rollback runbook; OpenAPI/typed clients and interactive workspaces | Execute Laravel/PostgreSQL/Valkey/queues and Flutter devices; bind parsers/renderers/storage/scanners/printers/workflow/notification/integration/configuration/profiling/remediation/add-on workers and official provider sandboxes; import approved data/settings, prove collision-safe numbering and add-on activation rollback, profile exact identities/relationships/money, execute cross-module approvals and one full year rollover; run RLS/concurrency/security/load/WCAG/restore evidence; obtain authenticated academic/data-owner/finance/privacy/operations/module-owner UAT approvals and separately authorize live cutover. Samples remain `ready_for_production: false` |

Phase 10 retains the previously accepted **Safe Import & Migration Control Center**, **Governed Document Center source complete**, **Integration Control Center**, Unified Workflow Center, Configuration Center and Data Quality Center boundaries; the Add-on Compatibility Center extends rather than replaces them.

## Next smallest executable sequence

Runtime acceptance now begins with the committed
`scripts/runtime-acceptance.sh` baseline. It must first prove that Laravel
migrates under the non-superuser PostgreSQL application role, every
tenant-owned table has forced RLS, Valkey workers preserve tenant context, and
the final migration can be rolled back and reapplied. Only after this gate is
green should Data Quality, Configuration, Integration and Unified Workflow
Center execution proceed.
Import approved non-secret settings, stable reference codes and historical
number allocations; prove schema validation, effective inheritance, atomic
allocation, drift quarantine and cache/worker invalidation under concurrency.
Bind only official sandbox secret references, prove webhook signature,
quarantine, retry/rate-limit and rotation behavior, then load approved
cross-module workflow sources and prove optimistic locking, maker-checker,
delegation, escalation and source completion under replay, cross-tenant and
concurrency attacks. Freeze approved Smart School snapshots, run published
data contracts and resolve every steward exception through reversible
remediation before academic-year rollover execution follows through the same
governed approval boundary.

1. Run the Laravel 13 application in a PHP/Composer/PostgreSQL environment.
2. Execute the control-plane, tenant-membership and Phase 3 migrations.
3. Execute the platform-operations and security/privacy schemas with forced-RLS
   tests; bind approved OpenTelemetry, Valkey, KMS/HSM, DLP/scanners, alerting
   and independent legal/audit evidence.
4. Run service/queue/incident/restore plus policy, subject-rights, key-rotation,
   vendor-risk, finding and attestation maker-checker journeys with immutable
   receipts.
5. Run provisioning, seven-step onboarding, activation, academic-session and complete SIS lifecycle Pest journeys.
6. Add adversarial RLS and cross-tenant HTTP/job/cache/export tests.
7. Bind mail, TOTP/WebAuthn and DNS providers and run owner-invitation plus activation journeys.
8. Import an approved sanitized Smart School rehearsal database through the reviewed onboarding templates.
9. Reconcile onboarding, sessions, classes, sections, students, households, guardians and
   enrollments against the reversible legacy-ID ledger.
10. Resolve every blocking duplicate/orphan review item and prove rollback before
   marking Phase 3 complete.
11. Execute the Phase 4 schema and adversarial cross-tenant attendance, timetable,
   marks, publication and export tests.
12. Execute learner/staff correction and substitution maker-checker journeys,
    exam setup/adapters, result acknowledgements and report queue retries/expiry.
13. Bind production PDF/XLSX/CSV renderers and verify authorized artifact
    checksums, object-storage isolation and deletion after expiry.
14. Reconcile legacy attendance, subject timetable, exam result and grade tables
    against approved sanitized production data.
15. Execute the Phase 5 schema and adversarial cross-tenant application,
    invoice, payment, allocation, adjustment, gateway and ledger tests.
16. Bind official JazzCash, Easypaisa, Stripe, PayPal and 2Checkout sandbox
    adapters behind the signed gateway-event contract.
17. Reconcile legacy fee masters, deposits, discounts, transport, admission
    payments, receipts and control totals against approved sanitized data.
18. Execute fee assignment, receipt queue, reminder maker-checker, accounting
    close and purpose-limited export journeys with queue retries and expiry.
19. Bind official gateway sandbox credentials through secret references only,
    verify raw webhook evidence and prove replay/concurrency behavior.
20. Execute the Phase 6 schema and adversarial cross-tenant course, enrollment,
    assessment, live-session, attendance-event and communication tests.
21. Bind official Zoom, Google Meet and BigBlueButton sandbox fixtures behind
    secret references and prove provider-event replay and schedule concurrency.
22. Execute the SCORM/xAPI/LTI package, statement and launch services against
    official conformance fixtures, including malformed archives, JWT/JWKS,
    nonce replay and concurrent duplicate events.
23. Execute discussion moderation, certificate issue/revocation, realtime and
    channel delivery workers with provider receipts, consent/quiet-hours,
    retries, expiry and tenant-isolated object storage.
24. Reconcile legacy Online Course, Zoom, Gmeet, homework, quiz, certificate
    and communication tables against an approved sanitized production database,
    resolve every blocker and prove rollback.
25. Execute Phase 7 employee, recruitment, leave/benefit, payroll, library,
    transport, hostel, inventory/procurement/assets, service-desk, wellbeing and
    campus-safety schema with adversarial cross-tenant and concurrency journeys.
26. Bind official scanner/RFID/NFC/GPS/device fixtures, bank/export renderers
    and tenant-isolated artifact storage behind purpose-limited adapters.
27. Execute expiry, retention, fine-ledger, GPS replay, safeguarding,
    procurement maker-checker, asset custody, emergency command, exact
    accountability, missing-person and reunification journeys.
28. Reconcile staff, payroll, book issues/reservations/fines, routes/GPS,
    hostel, stock/assets and visitor/service records against an approved
    sanitized database and prove rollback.
29. Execute Phase 8 metric, snapshot, risk-signal, consent, retrieval, assistant,
    runtime-policy, promotion-suite, extension, credential, career/alumni and pack schema with
    adversarial cross-tenant tests.
30. Bind approved aggregate retrieval sources and prove that direct identifiers,
    foreign-tenant records and non-cited evidence never enter AI context.
31. Execute OpenAI moderation and Responses fixtures with strict schemas,
    `store=false`, timeouts, refusal handling and the source-complete request,
    token, cost and circuit-breaker policies.
32. Obtain and verify Zero Data Retention where under-13/applicable digital
    consent data or deployment policy requires it.
33. Run English, Urdu and Arabic grounding, safety, refusal, bias, drift and
    prompt-injection promotion suites before enabling each assistant profile.
34. Bind real scanners and verify the source-complete extension signatures,
    malware checks, permission allowlists and isolated execution before
    tenant-specific activation.
35. Reconcile dashboard/report definitions, reviewed support indicators,
    authorized add-on manifests, Student CV, opportunity and alumni evidence
    against approved sanitized production data.
36. Execute the Phase 9 Flutter project with supported Android/iOS toolchains,
    analyzer, unit/widget/golden tests and signed debug devices.
37. Bind Keystore/Keychain, biometric unlock, encrypted local persistence,
    Play Integrity and App Attest/DeviceCheck behind the mobile trust boundary.
38. Execute student, guardian and teacher bootstrap, child switching, domain
    reads and allowlisted writes against accepted Laravel/PostgreSQL APIs.
39. Bind FCM/APNs secret references and execute consent, quiet-hour, locale,
    token-rotation, revocation and provider receipt journeys.
40. Run airplane-mode, packet-loss, retry, duplicate, clock-skew,
    background-termination and expected-version conflict tests.
41. Run phone/tablet, small-screen, dynamic-type, TalkBack, VoiceOver,
    English/Urdu/Arabic and RTL acceptance.
42. Bind payment-intent deep links and prove that only signed server webhooks
    settle a mobile payment.
43. Reconcile approved sanitized device/session/sync/push/bundle evidence,
    complete the 89-screen journey register and produce store-release proof.
44. Execute the Phase 10 release-readiness migration and seven governed release
    API operations against PostgreSQL with forced RLS.
45. Import an approved sanitized production database in five reversible waves
    and reconcile every row, relationship, event and money control total.
46. Run the cross-tenant HTTP, queue, cache, export, object-storage, AI and
    mobile attack matrix with zero unauthorized reads or writes.
47. Execute production-like performance, provider resilience, queue-lag,
    concurrency and error-budget acceptance.
48. Restore a real encrypted backup into an isolated environment and prove
    RPO, RTO and exact control totals with separate execution/verification.
49. Complete WCAG 2.2 AA plus English/Urdu/Arabic/RTL acceptance and obtain
    authenticated sign-off from all four UAT cohorts.
50. Prepare a new immutable release candidate, verify current evidence,
    separately decide go/no-go, execute the bounded cutover and retain tested
    rollback authority.
