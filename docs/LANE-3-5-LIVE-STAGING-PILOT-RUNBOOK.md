# Lane 3.5 — Live staging pilot stand-up runbook

Project: Rektrs School ERP + LMS. Target: https://staging.rektrs.com.
Preparation only; execution authority: Muse/supervisor. NOT RUN. This is the Markdown transcription of the S1 follow-on runbook delivered in chat; interactive checklists are represented as static checklists. Historical journey identities and physical SQL mappings remain provisional until supervisor evidence arrives.

## 1. Source and reference baseline

PreSkool design law and full plan verified on docs/preskool-and-plan-pack-20261203. Repository AGENTS.md, engineering skill and project memory previously reviewed. API contract and runtime scripts inspected at dd9e37b: packages/api-contracts/openapi.yaml, apps/platform/composer.json, scripts/runtime-acceptance.sh, scripts/verify-runtime-evidence.sh, scripts/expected-tenant-tables.mjs, compose.runtime.yaml, docs/FRESH_SAAS_SETUP.md, EnrollStudent.php, SubmitAttendanceRegister.php. Original 17-journey report and Lane 3 permission fix contents remain supervisor-held. OpenAPI cannot establish historical actors or fixtures. Distinguish verified contract operations, proposed execution steps and historical evidence. Rebind all operations to the actual merged revision before execution.

## 2. Execution prerequisites — mandatory release interlock

- [ ] Muse merges lane3-pilot-fixes-20261203; exact merged SHA recorded.
- [ ] Dokploy redeploys; release identity matches merged SHA.
- [ ] Canonical local gate passes merged source.
- [ ] Owner authorizes live platform-owner bootstrap.
- [ ] Authorized platform and school test identities available.
- [ ] Original 17-journey report supplied and mappings confirmed.
- [ ] Synthetic test-data manifest approved; tenant-scoped SQL access available.
- [ ] Second synthetic tenant approved for isolation testing.

HOLD until every prerequisite is satisfied. No live requests, deployment, legacy import, database reset, spending, RLS bypass or improvised administrator bootstrap authorized by this document.

### 2.1 Private execution manifest

| Variable | Source |
|---|---|
| BASE_URL | https://staging.rektrs.com |
| RUN_ID | Unique supervisor-assigned identifier |
| MERGED_SHA | Merge evidence |
| TENANT_A | Native pilot provisioning response |
| TENANT_B | Separately provisioned isolation fixture |
| INSTITUTION_A, CAMPUS_A | Authorized school context |
| SESSION_A | Native academic configuration |
| OWNER_A | Claimed owner |
| ACTOR_ROLE | Original journey role |
| IDEMPOTENCY_KEY | Unique per logical write; unchanged on exact retry |

Identifiers from authorized API responses/system selection, never fabricated for positive paths. Preserve existing pilot records; only approved synthetic data or supported exact replay. Do not replace an existing tenant with a reset.

## 3. Authentication and deployment smoke

School-contexts is POST /api/v1/auth/school-contexts (discoverSchoolContexts), a pre-token discovery operation, not authenticated GET. Request DiscoverSchoolContextsRequest; response SchoolContextDiscoveryDocument.

| ID | Request | Expected |
|---|---|---|
| SM-01 | GET /.well-known/rektrs-release.json | Intended deployed revision |
| SM-02 | GET /up | Healthy Laravel |
| SM-03 | GET / | Correct frontend/platform entry |
| SM-04 | POST /api/v1/auth/school-contexts | Valid credentials resolve authorized contexts |
| SM-05 | POST /api/v1/auth/tokens | Valid context and MFA permit token |
| SM-06 | GET /api/v1/auth/me | Correct identity and token boundary |
| SM-07 | GET /api/v1/academics/structure | Scoped academic structure |
| SM-08 | GET /api/v1/sis/students | Authorized roster or genuine empty state |
| SM-09 | DELETE /api/v1/auth/token | Current token revoked |
| SM-10 | Repeat protected read using revoked token | Authentication rejected |

Platform bootstrap owner-held; no improvised seed, privilege escalation or SQL account creation. For a newly provisioned school, execute SM-04 onward after native activation/MFA.

Discovery fields: email, password. Token issuance: email, password, device_name; tenant_id and mfa_code where required. Context discovery supplies authorized tenant/institution/campus/session selections. Correct password alone must not bypass MFA. Use fresh TOTP, preserve replay protections, redact secrets and bearer tokens.

Headers per individual operation: Authorization: Bearer token; X-Tenant-ID, X-Institution-ID, X-Campus-ID, X-Academic-Session-ID (UUIDs); Idempotency-Key (16–180 characters). Not every operation requires all headers.

## 4. Fresh pilot provisioning

Bootstrap steps are not necessarily separate historical journeys.

### PROV-01 — Resolve platform state
Authorized MFA-verified platform operator:
POST /api/v1/auth/tokens → GET /api/v1/auth/me → GET /api/v1/platform/plans → GET /api/v1/platform/tenants.
Check approved plan and authority. Check existing Rektrs Pilot School; if a distinct fresh run is required, supervisor approves unique synthetic school identity.

### PROV-02 — Provision empty tenant
POST /api/v1/platform/tenants. Required fields:
- legal_name, slug: approved synthetic name and unique identifier.
- plan_code: select from platform plans.
- data_region, currency, locale, timezone: supported selections.
- institution_name, campus_name, campus_code: approved new master values.
- owner_email: owner-controlled test address.

Retain tenant ID and receipt securely; GET /api/v1/platform/tenants/{tenant}. Expect one onboarding tenant, institution, campus, subscription and entitlements; zero imported learner/family records. Exact retry using original replay key per operation contract must not duplicate tenant.

### PROV-03 — Owner invitation and claim
Platform operator POST /api/v1/platform/tenants/{tenant}/fresh-setup/owner-invitations with invitation_key, email (exact provisioning-bound address), expires_at.
Invited owner POST /api/v1/auth/fresh-school-owner/claim with tenant_id, invitation_id, invitation_token (one-time 64 hex), email, name, password (minimum 14 characters).
Expect claimed owner and legitimate onboarding authority only. Owner claim does not prove invited staff registration.

### PROV-04 — Initial academic configuration
POST /api/v1/platform/tenants/{tenant}/fresh-setup/academic-configuration.
Required session: code, name, starts_on, ends_on.
Required program: code, name.
Required classes[]: code, name, sections[]. Each section: code, name, optional capacity.
One to twelve classes, one to four sections/class. New master names/codes are legitimate creation inputs; later use selections. Expect native hierarchy and no learner records.

### PROV-05 — Launch preflight and activation
POST /api/v1/platform/tenants/{tenant}/fresh-setup/launch-preflight
→ POST /api/v1/platform/tenants/{tenant}/fresh-setup/activation-requests (request_key; readiness_checksum deprecated/ignored for fresh schools)
→ POST /api/v1/platform/tenants/{tenant}/fresh-setup/activation-requests/{activationRequest}/approval (approval_confirmed for explicit MFA-verified Platform Super Admin consent)
→ GET /api/v1/platform/tenants/{tenant}.
Server derives readiness. Fresh SaaS docs describe a single-platform-super-admin exception, while contract summary says separate authorized operator. Follow actual landed policy; never generalize that exception to fee-plan maker-checker.

### PROV-06 — Owner MFA and operational access
Native /school-owner/onboarding; POST /api/v1/identity/mfa/enrollments → POST /api/v1/identity/mfa/enrollments/{enrollment}/verify. Placement relative to activation follows landed state machine and permitted actions.
POST /api/v1/auth/school-contexts → POST /api/v1/auth/tokens → GET /api/v1/auth/me → GET /api/v1/academics/structure → GET /api/v1/sis/students.
Expect real active owner context, academic data and genuine empty roster before enrollment.

## 5. Seventeen-journey execution matrix

P01–P10 are provisional mappings, not claimed historical identities. Bind original report before execution. All paths below use /api/v1 prefix. Expected 11 full PASS, 1 PASS_REDUCED, 5 KNOWN_FAIL after repair; zero new regressions.

| ID | Journey | Expected |
|---|---|---|
| P01 | Fresh tenant provisioning | PASS (provisional) |
| P02 | School owner claim | PASS (provisional) |
| P03 | Activation/context | PASS (provisional) |
| P04 | Academic configuration | PASS (provisional) |
| P05 | Native student/family enrollment | PASS (provisional) |
| P06 | Student/household readback | PASS (provisional) |
| P07 | Attendance | PASS (provisional) |
| P08 | Admissions | PASS (provisional) |
| P09 | LMS | PASS (provisional) |
| P10 | Staff invitation | PASS (provisional) |
| P11 | Subject-free timetable | PASS_REDUCED |
| P12 | Operations permission repair | PASS |
| P13 | Subject/offering creation | KNOWN_FAIL |
| P14 | Invited staff account creation | KNOWN_FAIL |
| P15 | Independent fee-plan publication | KNOWN_FAIL |
| P16 | Fresh finance initialization | KNOWN_FAIL |
| P17 | Exam setup/invalid offering | KNOWN_FAIL |

### P01–P04
P01 PROV-01/02: native provisioning, empty-data reconciliation, exact replay.
P02 PROV-03: valid claim, no duplicate identity.
P04 PROV-04: correct hierarchy, no learner records.
P03 PROV-05/06: governed activation, MFA, context. Execute P04 before P03.

### P05 — Native enrollment
Original registrar or authorized owner. GET /academics/structure; select context, section and numbering sequences; POST /sis/students; GET /sis/students/{student}; GET /sis/students; GET /sis/households.
Required: student_number_sequence_id, household_number_sequence_id, period_key, given_name, date_of_birth, admitted_on, household_name, guardian_given_name, guardian_relationship, academic_section_id; at least one of guardian_email/guardian_phone (controlled synthetic contact).
Verify one student, correct household/guardian links, enrollment and numbering. Exact replay must not duplicate rows. No communications to third-party contacts.

### P06 — Readback
Authorized SIS reader: GET /sis/students → GET /sis/students/{student} → GET /sis/households → GET /academics/structure.
Compare actual roster/household records, scoped section counts and SQL. Refresh must not replace real records with rehearsal fixtures or expose unrelated guardian details.

### P07 — Attendance
Original operator: GET /academic-operations/attendance → GET /sis/students → POST /academic-operations/attendance-registers → GET /academic-operations/attendance.
Required academic_section_id, attendance_on, scope (daily/period/subject), entries from authorized roster. Preserve original scope; do not expand daily to subject attendance. Verify persisted register, entry count, statuses, audit and exact replay.

### P08 — Admissions
Original operator: GET /admissions/overview → POST /admissions/applications → POST /admissions/applications/{application}/transitions → GET /admissions/applications.
Only if historical flow included conversion: POST /admissions/applications/{application}/enrollment-conversions → GET /sis/students.
Use original transition sequence/stopping point; verify persisted status, actor, audit and no duplicate conversions.

### P09 — LMS
Original LMS actor: GET /lms/overview → GET /lms/courses → POST /lms/courses.
Only if historically exercised: POST /lms/courses/{course}/publication and /enrollments. Verify real course state, scope and readback; preserve independent publication. Not proof of full LMS/provider/device acceptance.

### P10 — Staff invitation
Authorized tenant identity administrator: GET /identity/roles → POST /identity/invitations.
Required invitation_key, email, role_key, permissions, expires_at. Select role and permissions from system catalog; no invented broad grants. Verify intended recipient, expiry, persistence and role scope. Stop at original invitation boundary.

### P11 — Reduced timetable
GET /academics/structure → GET /academic-operations/timetable → POST /academic-operations/timetable-entries → GET /academic-operations/timetable.
Required academic_section_id, weekday (1–7), starts_at/ends_at (HH:MM); nullable subject_offering_id and teacher_membership_id; optional room_code, notes. Preserve original subject-free fixture, subject_offering_id null. One persisted entry in correct section, readback. PASS_REDUCED, not full timetable.

### P12 — Operations repair
Original exact operation and 17 permission identifiers supervisor-held. Contract reads: GET /operations/overview, /people, /library, /transport, /hostel, /inventory, /front-office.
Bind exact failed request; authenticate original actor; repeat; verify success; unauthorized actor remains denied; unrelated roles/tenants acquire no access; reconcile persisted result. Permission registration alone is not enforcement proof.

## 6. Five known failures

### P13 — Subjects/offering
GET /academics/structure; inspect native configuration and authorized selections; attempt original creation workflow; record missing action. Do not invent POST /subjects or insert records. KNOWN_FAIL.

### P14 — Staff account
Confirm P10 invitation; follow recipient acceptance experience. Contract POST /identity/invitations/{invitation}/accept exists but usable account creation is missing. Reproduce original registration step. No direct account insertion. KNOWN_FAIL.

### P15 — Fee-plan independent publication
GET /finance/fee-plans → POST /finance/fee-plans operation=stage → confirm staged state → original operation=publish via independent checker. Required name, code, currency, billing_frequency and lines[] (fee_code, name, positive integer amount_minor). Second tenant actor unavailable under P14. No improper publication. Correct same-user denial is security PASS within KNOWN_FAIL.

### P16 — Finance initialization
GET /finance/overview → GET /finance/family-accounts → GET /finance/operations.
Check FINANCE_INVOICE, FINANCE_RECEIPT, FAMILY_ACCOUNT sequences and actual family account. Contract exposes POST /finance/family-accounts/{account}/invoices, /payments and /finance/payments/{payment}/receipt-jobs. Stop if prerequisites absent; no fabricated IDs, no real money, no parallel ledger. Later authorized synthetic transactions only through existing fee deposit path. KNOWN_FAIL.

### P17 — Exam and invalid offering
POST /academic-operations/exams: required name, code, exam_type, starts_on, ends_on, assessments[]. Each assessment requires academic_section_id, subject_offering_id, title, maximum_marks, pass_marks.
Positive path blocked by P13. Negative path: reproduce original invalid subject_offering_id exactly once with supervisor authorization. Historical HTTP 500 instead of governed 422; record defect, not correct behavior. Verify no partial exam/assessment writes. KNOWN_FAIL.

## 7. SQL reconciliation

Restricted supervisor-authorized PostgreSQL connection using school_app, NOBYPASSRLS, non-superuser; read-only transactions. Never disable policies, change role or correct data directly. None of these queries executed. Physical names/columns not exhaustively verified: confirm mappings against merged migrations before executing any domain query.

### SQL-01 — Connection role

```sql
SELECT current_user, rolsuper, rolbypassrls
FROM pg_roles WHERE rolname = current_user;
```

Expected school_app | false | false. Stop otherwise.

### SQL-02 — Transaction-local scope

```sql
BEGIN TRANSACTION READ ONLY;
SELECT set_config('app.tenant_id', :'tenant_a', true);
SELECT current_setting('app.tenant_id', true);
-- Run the applicable reconciliation queries in this transaction.
ROLLBACK;
```

Use psql variables approved by supervisor; scope must not persist.

### SQL-03 — Tenant table inventory

```sql
SELECT DISTINCT table_schema, table_name
FROM information_schema.columns
WHERE table_schema = current_schema() AND column_name = 'tenant_id'
ORDER BY table_name;
```

Compare against node scripts/expected-tenant-tables.mjs (verified source-derived migration manifest).

### SQL-04 — Fresh emptiness

```sql
SELECT table_name FROM information_schema.tables
WHERE table_schema = current_schema()
AND table_name IN ('students','households','guardians','enrollments','student_guardians');
```

After mapping confirmation:

```sql
SELECT 'students' AS entity, COUNT(*) AS total FROM students WHERE tenant_id = :'tenant_a'
UNION ALL SELECT 'households', COUNT(*) FROM households WHERE tenant_id = :'tenant_a'
UNION ALL SELECT 'guardians', COUNT(*) FROM guardians WHERE tenant_id = :'tenant_a'
UNION ALL SELECT 'enrollments', COUNT(*) FROM enrollments WHERE tenant_id = :'tenant_a';
```

All zero before native enrollment. Also verify student_guardians zero once schema confirmed.

### SQL-05 — Academic counts

```sql
SELECT 'academic_sessions' AS entity, COUNT(*) AS total FROM academic_sessions WHERE tenant_id = :'tenant_a'
UNION ALL SELECT 'academic_programs', COUNT(*) FROM academic_programs WHERE tenant_id = :'tenant_a'
UNION ALL SELECT 'academic_classes', COUNT(*) FROM academic_classes WHERE tenant_id = :'tenant_a'
UNION ALL SELECT 'academic_sections', COUNT(*) FROM academic_sections WHERE tenant_id = :'tenant_a';
```

Expected fixture totals; illustrative 1 session, 1 program, 3 classes, 6 sections, not historical fixture.

### SQL-06 — Hierarchy

```sql
SELECT s.id AS section_id, c.id AS class_id, p.id AS program_id
FROM academic_sections s
JOIN academic_classes c ON c.id = s.academic_class_id AND c.tenant_id = s.tenant_id
JOIN academic_programs p ON p.id = c.academic_program_id AND p.tenant_id = c.tenant_id
WHERE s.tenant_id = :'tenant_a';
```

Confirm FK names; every section must resolve to intended class/program, no missing/foreign links.

### SQL-07 — Enrollment count

```sql
SELECT academic_session_id, academic_section_id, COUNT(*) AS active_enrollments
FROM enrollments
WHERE tenant_id = :'tenant_a' AND campus_id = :'campus_a'
AND academic_session_id = :'session_a' AND status = 'active' AND ended_on IS NULL
GROUP BY academic_session_id, academic_section_id ORDER BY academic_section_id;
```

Compare academic structure and SIS roster readback with UI.

### SQL-08 — Duplicate enrollment

```sql
SELECT student_id, academic_session_id, COUNT(*) AS active_count
FROM enrollments
WHERE tenant_id = :'tenant_a' AND status = 'active' AND ended_on IS NULL
GROUP BY student_id, academic_session_id HAVING COUNT(*) > 1;
```

Expected zero for tested scope. Exact replay compare before/after students, households, guardians, enrollments, enrollment receipts.

### SQL-09 — Attendance reconciliation

```sql
SELECT status, COUNT(*) AS entry_count
FROM attendance_entries
WHERE tenant_id = :'tenant_a' AND attendance_register_id = :'register_id'
GROUP BY status ORDER BY status;
```

Confirm physical table, status and foreign-key names. Match submitted fixture and read API; no duplicate entries or outside-section enrollment.

### SQL-10 — Attendance audit

```sql
SELECT COUNT(*) AS audit_count FROM audit_events
WHERE tenant_id = :'tenant_a' AND action = 'attendance.register.submitted'
AND aggregate_type = 'attendance_register' AND aggregate_id = :'register_id';
```

Action and aggregate source verified; confirm physical table. Exact replay must not duplicate logical audit event.

### SQL-11 — Remaining domain schema discovery

```sql
SELECT table_name, column_name, data_type FROM information_schema.columns
WHERE table_schema = current_schema()
AND table_name ~ '(admission|course|invitation|membership|fee|finance|invoice|receipt|number|subject|exam|assessment|timetable)'
ORDER BY table_name, ordinal_position;
```

Bind actual resource IDs and verified table/column mappings:
| Journey | Independent proof |
|---|---|
| P01 | Exactly one provisioned tenant for run |
| P02 | One claimed owner and intended membership |
| P03 | Tenant/institution/campus activation |
| P04 | Academic hierarchy counts and links |
| P05 | Student/guardian/household/enrollment integrity |
| P06 | API roster equals scoped SQL |
| P07 | Attendance totals and audit |
| P08 | Admission status and transition history |
| P09 | Course status and historical child records |
| P10 | Recipient binding, status, expiry |
| P11 | One subject-free timetable entry |
| P12 | Repaired operation persisted result |
| P13 | No unsupported subject records created |
| P14 | No unauthorized account/active membership |
| P15 | Staged plan unpublished |
| P16 | Missing sequences and family account |
| P17 | No partial exam or assessment |

### SQL-12 — Finance prerequisite fragment

```sql
WHERE tenant_id = :'tenant_a'
AND code IN ('FINANCE_INVOICE','FINANCE_RECEIPT','FAMILY_ACCOUNT')
```

Not executable alone; bind sequence table and code column from merged configuration migration or TenantNumberAllocator. Historical expectation: absent sequences and family account. Future financial reconciliation integer minor units, governed fee-deposit ledger only.

### SQL-13 — Atomic failure reconciliation

For P13–P17 capture scoped counts/status before request, execute original failure, record HTTP status and correlation ID, query same records after, compare and verify no unintended child records, memberships, financial entries or publications. Failure response alone is not rollback proof.

## 8. RLS and isolation proof

### RLS-01 — Policy inventory

```sql
SELECT tables.table_name, classes.relrowsecurity, classes.relforcerowsecurity,
COUNT(policies.policyname) AS policy_count,
MAX(policies.policyname) AS policy_name,
MAX(policies.permissive) AS policy_mode,
MAX(policies.cmd) AS policy_command,
MAX(policies.qual) AS using_predicate,
MAX(policies.with_check) AS write_predicate
FROM (
 SELECT DISTINCT table_schema, table_name FROM information_schema.columns
 WHERE table_schema = current_schema() AND column_name = 'tenant_id'
) tables
JOIN pg_namespace namespaces ON namespaces.nspname = tables.table_schema
JOIN pg_class classes ON classes.relnamespace = namespaces.oid
 AND classes.relname = tables.table_name AND classes.relkind = 'r'
LEFT JOIN pg_policies policies ON policies.schemaname = tables.table_schema
 AND policies.tablename = tables.table_name
GROUP BY tables.table_name, classes.relrowsecurity, classes.relforcerowsecurity
ORDER BY tables.table_name;
```

Every tenant table: RLS enabled and forced; one policy tenant_isolation, PERMISSIVE, ALL. Both USING/WITH CHECK match canonical normalized predicate:
```sql
((tenant_id)::text=nullif(current_setting('app.tenant_id'::text,true),''::text))
```

### RLS-02 — Missing context

```sql
BEGIN TRANSACTION READ ONLY;
SELECT set_config('app.tenant_id', '', true);
SELECT COUNT(*) AS visible_students FROM students;
ROLLBACK;
```

Zero visible rows; stop immediately on disclosure.

### RLS-03 — Two tenants

Provision approved Tenant B natively; distinguishable synthetic fixture in each tenant. Verify own-record positive control in each context.

```sql
BEGIN TRANSACTION READ ONLY;
SELECT set_config('app.tenant_id', :'tenant_a', true);
SELECT COUNT(*) FROM students WHERE tenant_id = :'tenant_b';
ROLLBACK;
```

Expected zero. Repeat reversed; positive own reads required to rule out vacuous pass.

### RLS-04 — API boundary matrix

| Probe | Expected |
|---|---|
| A token/A headers | A records only |
| B token/B headers | B records only |
| A token/B headers | Governed denial |
| A token/B student ID | No foreign disclosure |
| A token/B institution | Denial |
| A token/B campus | Denial |
| A token/B session | Denial |
| Missing required context | Governed rejection |
| Invalid/revoked token | Authentication rejected |
| A → B → A sequential requests | No pooled context leakage |

Use controlled synthetic IDs; status according to landed contract, e.g. 403 or deliberate 404.

### RLS-05 — Cross-tenant write rejection
Candidate: attendance submission with B enrollment in A context. Expect rejection, no successful receipt, no cross-tenant mutation or sensitive error data; before/after scoped SQL for both tenants. Direct SQL mutation attacks only in isolated canonical test environment, not live staging.

### RLS-06 — Teardown
Use existing governed tenant lifecycle with supervisor approval and synthetic manifest. If unavailable, retain restricted fixture and report cleanup gap. No arbitrary deletion or reset.

## 9. Canonical gate rerun

Verified apps/platform/composer.json: php artisan config:clear --ansi; pint --parallel --test; phpstan analyse --memory-limit=1G; php artisan test. Combined composer test.

Exact merged local checkout:
```bash
git status --short
git rev-parse HEAD
cd apps/platform
composer test
```

Clean tree, intended merged SHA, isolated test configuration, never live database.

Canonical full runtime harness (from repository root on isolated local Docker host):
```bash
bash scripts/runtime-acceptance.sh
```

Uses compose.runtime.yaml, migration hashes, isolated Compose project, build, PostgreSQL/Valkey startup, migrations, about/config/route inspection, composer test, last-migration rollback and reapply, app/worker/scheduler health, worker probe, forced-RLS inventory, image identities, checksums and cleanup. WARNING: rollback and volume removal are destructive within the isolated test stack; never run against Dokploy/live database.

Current merged-tree evidence supplied by the supervisor at staging commit 71cc8ce: Pest 398 passed / 2,642 assertions, zero failures. This is the current reported staging baseline, not a result executed by this documentation task. Pint PASS and Larastan clean remain the supplied Lane 3 baseline unless newer exact-head gate evidence supersedes them. Re-run the local canonical gate on the exact merged tree before any future code promotion; do not treat this docs-only update as gate execution.

Local evidence distinction: scripts/verify-runtime-evidence.sh rejects non-numeric workflow IDs and local evidence. Retain genuine local gate evidence, verify checksums, SHA, test results, migration manifest, restricted role and service health. Do not fabricate numeric workflow ID or trigger Actions just to satisfy historical verifier. Owner's local-gate policy governs; verifier modification separate task.

Security: OCR/open-code-review, Semgrep, Gitleaks, Bandit where applicable, manual authorization review. No blocking findings; free tools only.

## 10. Execution order

A. Muse merge/exact-head gate.
B. Dokploy redeploy/release health.
C. Owner-authorized platform bootstrap.
D. Native fresh provisioning/empty proof.
E. Owner claim, academics, activation, MFA.
F. Re-run original successful journeys.
G. Corrected operations permission journey.
H. Reproduce five known failures without workaround.
I. Scoped SQL reconciliation and two-tenant RLS proof.
J. Final gate evidence/supervisor decision.

## 11. Supervisor execution register

Fill actual verdict and evidence reference for each row; no prefilled execution claims.

| ID | Expected | Actual | Evidence |
|---|---|---|---|
| P01 | PASS | NOT_RUN | pending |
| P02 | PASS | NOT_RUN | pending |
| P03 | PASS | NOT_RUN | pending |
| P04 | PASS | NOT_RUN | pending |
| P05 | PASS | NOT_RUN | pending |
| P06 | PASS | NOT_RUN | pending |
| P07 | PASS | NOT_RUN | pending |
| P08 | PASS | NOT_RUN | pending |
| P09 | PASS | NOT_RUN | pending |
| P10 | PASS | NOT_RUN | pending |
| P11 | PASS_REDUCED | NOT_RUN | pending |
| P12 | PASS | NOT_RUN | pending |
| P13 | KNOWN_FAIL | NOT_RUN | pending |
| P14 | KNOWN_FAIL | NOT_RUN | pending |
| P15 | KNOWN_FAIL | NOT_RUN | pending |
| P16 | KNOWN_FAIL | NOT_RUN | pending |
| P17 | KNOWN_FAIL | NOT_RUN | pending |

Each evidence record: deployed SHA, UTC timestamp, tenant, actor role, fixture reference, expected/actual, sanitized screenshot/API operation/HTTP status/correlation ID, persisted-state reconciliation, scope verification, known blocker, reviewer. Never retain credentials, MFA secret, recovery codes, tokens or real PII.

## 12. Close-out and stop conditions

Exact deployed SHA; login/MFA/discovery and empty state pass; prior passing journeys unchanged; operations repaired; reduced timetable retained; five exact known blockers reproduced; successful writes reconcile; zero unauthorized disclosure/mutation; canonical gate green; scans clear.
Expected 11 full PASS + 1 reduced PASS + 5 KNOWN_FAIL = 17, zero new regressions. This is not executed evidence.
Suspend on cross-tenant disclosure, unauthorized finance write, duplication, unexpected activation, auth regression or unrelated mutation. Unexpected success of known failure requires investigation and source verification. Rollback decision belongs to Muse. Provider conformance, remaining fixes, backup/restore, browser acceptance and owner UAT are separate. Full pilot acceptance not claimed; production NO-GO.

## 13. Outstanding evidence binding

Original 17-journey report: exact identities, payloads, roles, order and fixtures. Lane 3 permission diff/test contents: P12 and exact identifiers. Merged migrations/models: remaining physical SQL mappings. Merged commit/redeploy record: exact live identity. Owner-held platform bootstrap. School-contexts operation independently verified.
Until bound, this is source-grounded preparation rather than exact historical replay. No application code or live execution.

## 14. REPORT

Task LANE_3_5; documentation only; governing references, API inventory, canonical gate source and RLS contract verified; historical journey binding supervisor pending; SQL schema binding partial. Execution interlocks, smoke, provisioning, seventeen-journey matrix, reconciliation, isolation, gate and register prepared. Local canonical gate not executed in documentation lane; no live requests, tenant creation, SQL execution, deployment, CI runs or money spent. This Markdown delivery is authorized separately from the original no-branch assignment. Muse alone integrates. READY FOR VERIFICATION (documentation; live execution pending).
