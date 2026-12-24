## 13 October 2026 — Checkpoint 75 candidate: single-admin fresh SaaS activation

## 11 December 2026 — cycle 451 canonical native verification

Canonical runtime entry and verifier now support a real Docker-free local backend. PostgreSQL/Valkey, live Laravel HTTP, persistent queue receipt, scheduler execution, rollback/reapply and empty-school restore pass. All source/lint run with code-enforced exact 10+10 exclusions and negative drift tests. See `EMPTY_TENANT_NATIVE_451_REPORT.md`; no production acceptance is inferred.

## 11 December 2026 — cycle 420 empty-school recovery closeout

Reverified exact 1b5ba97e in a clean checkout. Explicit UTC database connections fix the two recorded bearer-auth failures on regional restore servers. Expanded Laravel suite passes 16 tests / 219 assertions; 43 focused Node tests pass. Three onboarding lint errors fixed without design changes. Synthetic recovery passes in 1,904 ms across all 396 forced-RLS tables; learners/families/imports remain empty. Docker absence is reproduced by both a safe capability probe and the canonical gate (exit 127). Unrelated baseline failures are hash-triaged in `EMPTY_TENANT_RECOVERY_420_REPORT.md`; production posture unchanged.

## 11 December 2026 — supervisor cycle 367

Empty-school evidence now fails closed on wrong/unset tenant scope. A local synthetic PostgreSQL dump/restore verifies one activated empty school and one pending empty school, exact records/receipts/replay and all 396 forced-RLS tenant tables. Four Laravel tests (38 assertions), 21 targeted Node tests, Pint and Larastan passed. Production posture remains unchanged; baseline source/lint/auth failures and container/live recovery gates are recorded in `EMPTY_TENANT_RECOVERY_367_REPORT.md`.


- The live pilot school has seven verified onboarding steps and a pending activation request; the current maker/checker fresh-school rule prevents a sole platform owner from approving their own request. User clarified a single Platform Super Admin owns approval.
- Fresh schools (`data_setup_mode=fresh_start`) now permit a single MFA-verified Platform Super Admin to explicitly confirm a pending request, even if that operator initiated it. Exact readiness, run locks, tenant forced RLS, unique request replay, non-superadmin denial, and audit evidence remain enforced.
- Approval evidence is derived on the server from the bound request/readiness/operator instead of manually entered SHA-256. The connected Platform Admin approval action uses an explicit confirmation checkbox.
- Historical/legacy governed workflows **retain independent actor approval**, and other high-risk finance/governance maker-checker controls are unchanged.
- **Full self-service school signup and verified paid subscription are not built by this change.** ProvisionTenant is still platform-operator only and the existing QA Pilot plan is a trial. Before real paid plans, build public register/verify/choose-plan/checkout flows and signed provider webhook, settlement/reconciliation, retry, refund/dunning and subscription entitlement gates.
- Feature PR candidate only; exact-head PHP style, source QA and canonical runtime, then staging/Dokploy UAT are required. Never reset the existing school or import Smart School student/family records. Production remains NO-GO.

## 10 October 2026 — Checkpoint 74 native academic onboarding candidate (unverified feature branch)

- Created feature/checkpoint-74-native-academic-setup from merged staging 5bfc8bc5; no automatic production or Dokploy deployment.
- Native fresh onboarding now creates a real current academic session, school program, 1–12 classes and 1–4 sections per class in existing PostgreSQL tenant-RLS tables. No learner/guardian/family rows and no legacy import.
- Recorded academic setup checksum is recomputed from actual native records; setup is idempotent for exact payloads and rejects changed input, prior configuration, unauthorized actors and duplicate class/section codes. Manual fresh academic evidence is rejected.
- Server-owned launch preflight binds verified owner, persisted academics, fresh zero-data evidence, subscription, plan/entitlements and zero blockers. Approval re-evaluates current checksums to fail closed on drift. No invented provider/browser acceptance.
- Platform Admin now has connected academic configuration and preflight controls. Fresh activation requests derive the readiness fingerprint on the server, not from entered arbitrary SHA-256 text; independent approval remains mandatory.
- Source and canonical runtime CI, staging Dokploy deployment, browser UAT and production signoff are not verified for this candidate. Verified checkpoint remains 72; production NO-GO and 0 operationally accepted modules.

## 10 October 2026 — Checkpoint 73 production owner route reachability fix

- Dokploy gateway previously forwarded only API/health paths to Laravel; native Laravel/Inertia `/school-owner/onboarding` could not be reached through the public origin.
- Added explicit Caddy gateway proxy paths for the page and Laravel Vite `/build/*` assets, linked claim-page success to owner MFA, and added source boundary assertions.
- This change requires **fresh exact-head Source Quality, canonical Runtime and live Dokploy route verification**. Do not treat the earlier pre-routing green runs as acceptance of this new candidate.

## 10 October 2026 — Checkpoint 73 owner MFA backend candidate, still feature branch

- Latest pre-TOTP production UI head `4299afb7`: canonical Platform Runtime 38071452859 **passed**, Source Quality 38071452766 **failed one test**, from a false-positive storage-name assertion matching a safety comment.
- Identified that `MfaChallengeBroker` previously had only an interface. Implemented concrete encrypted tenant TOTP, transactional MFA enrollment/verification, fail-closed unsupported WebAuthn, and one-time-only recovery code receipts.
- Added a non-destructive schema expansion for encrypted secret envelopes; retained forced tenant RLS and all existing records. School owner UI can now resume MFA after page reload / expired restricted session.
- Added synthetic fresh-school end-to-end testing: activation boundary, restricted token, real TOTP challenge, tampered checksum denial, verified enrollment, replay denial, unrestricted token only after MFA, and zero learner/family/enrollment rows.
- **This candidate is not merged/deployed.** Exact-head Source Quality, canonical runtime, browser/role UAT, provider email delivery, native academic setup and Dokploy live smoke remain separate acceptance gates. Verified checkpoint remains 72; operational modules accepted remain zero.

## 10 October 2026 — Checkpoint 73 production owner onboarding candidate (feature branch)

- Prior head `e5e82f9` passed Source Quality (37976487754) and canonical Platform Runtime (37976487671); neither proves live staging nor the new production UI.
- Added the actual Laravel/Inertia `/school-owner/onboarding` route, owner invitation claim, post-activation restricted-token sign-in, TOTP secret enrollment, MFA verification and one-time recovery code display.
- Production React UI uses memory-only secrets, no browser storage, and a restricted token client that rejects a `tenant:access` ability before MFA.
- Added source/transport tests. **These later commits need their own Source Quality, runtime and authenticated browser evidence.** PR #54 remains draft, staging and checkpoint 72 unchanged.

## 9 October 2026 — checkpoint 73 candidate: fresh owner identity claim (not merged)

- Created isolated branch `feature/checkpoint-73-fresh-owner-claim` from verified checkpoint 72.
- Reused existing tenant invitation/membership and authentication boundaries to introduce owner invitation issue and one-time claim endpoints; enforced immutable owner recipient hash from provisioning.
- Server generates and verifies the owner identity step from the accepted invitation and new/existing verified user, with pending-MFA membership. Arbitrary manual owner evidence is rejected, and activation checks live claimed identity.
- Added Platform Admin invitation UI, independent owner claim page at `/school-owner/claim`, typed transport, OpenAPI declarations and HTTP acceptance assertions.
- Initial CI identified four outdated OpenAPI operation-count assertions (404 versus 406) and duplicate/unordered PHP test imports; patched these on the candidate branch. Latest CI gate outcome still requires exact-SHA verification.
- This is **feature-branch code only**. No canonical test/CI success, PR merge, staging deployment, provider/email delivery, new school owner MFA or production acceptance may be inferred. Checkpoint remains 72 until evidence-gated merge and smoke verification.

# Project chronicle and decision index

## 4 October 2026 — checkpoint 72 connected fresh setup delivered

- PR #53 connects persisted setup evidence, readiness, activation requests and
  independent approvals through the existing MFA platform console. Normal
  tenant/support policy is unchanged; legacy imports are disabled for fresh schools.
- Exact merged canonical runtime passed 126 tests/972 assertions; full source and
  frontend build passed 553 tests. Checkpoint-72 Dokploy marker/health passed.
- New owner accounts, academic records and authenticated native new-data role
  acceptance remain next. Zero modules accepted; production remains **NO-GO**.

## 4 October 2026 — checkpoint 71 staging reachability recovered

- Follow-up commit `99fc96a4d541ab8bb4a535b710c89568f99caeb2` passed Source Quality 37155671428 and live smoke 37155671408. The checkpoint-71 marker matched on attempt 3, followed by successful Laravel `/up` and frontend checks; retained artifact 11285906532 preserves the passing result.
- The previous 504/timeout attempt remains historical evidence. No runtime or deployment configuration was changed to recover reachability, and the upstream root cause has not been established from VPS logs.
- Fresh SaaS runtime evidence remains 121 tests and 883 assertions. Authenticated owner UI and native new-school role acceptance are next; no legacy data or physical database reset is required. Production remains **NO-GO**.

## 4 October 2026 — checkpoint 71 post-merge staging outage

- Source Quality 37154100729 passed on `b7d55a34843be213e25e8f04798a750a7f5f9269` after correcting an obsolete assertion that treated fresh owner onboarding as connected. The authenticated owner UI remains pending.
- Live smoke 37154100698 timed out while marker requests received no bytes. Its retained capture returned HTTP 504 for both Laravel `/up` and frontend; artifact 11285496328 preserves the failed result. Current staging is blocked, despite earlier checkpoint-71 passes.
- The difference from the immediately preceding live-passed commit is one source-test assertion. Runtime and Dokploy configuration did not change. VPS/Dokploy upstream logs are required before attributing or fixing the gateway failure; do not reset any database to address it.
- Fresh SaaS scope and the passed 121-test/883-assertion runtime evidence remain valid. Restore staging reachability and rerun live smoke before owner/role acceptance. Production remains **NO-GO**.

## 4 October 2026 — checkpoint 71 fresh SaaS school setup

- User requirement supersedes the migration backlog: build a fresh SaaS app; never import old students or related data. No real institution PII was imported. Closed PR #51 without merging its target-reconciliation implementation.
- New school provisioning records `fresh_start`, verifies empty learner/family/enrollment/import records and locks system-generated database evidence. Owner identity, academic setup and launch readiness complete the seven-step setup without a legacy import plan. Activation revalidates exact step keys, empty data and independent approval.
- Fresh tenants reject legacy onboarding plans, Smart School import batches and both privileged SIS migration executors. Existing historical onboarding contracts are preserved. The SaaS setup preview reflects fresh data instead of import rehearsal.
- PR #52 merged at `60bfa163548b8bd5e4245d618d1bc8e13ac40641`. Final-head Source Quality 37153142243 and canonical Platform Runtime 37153142174 passed (121 tests, 883 assertions; artifact checkout b6efa311ed5417fe42f7a34692cc1891911de45e). Merged Source Quality 37153460056, canonical Platform Runtime 37153460064 (121 tests, 883 assertions) and live Dokploy smoke 37153460033 passed. Fresh owner onboarding, native new-record role UAT, providers/devices, security/performance/accessibility, restore and production cutover remain external. Production remains **NO-GO**.

## 3 October 2026 — checkpoint 70 separately approved SIS PII execution

- Merged checkpoint 69 at `ad76418f021f4a29243b30d2d01b973694518cb1`; merged Source Quality run 37144803702 and live Dokploy smoke run 37144803720 passed. Checkpoint 69 passed before the next migration slice was merged.
- Added a dry-run-first operator command and PostgreSQL action requiring committed structure plus a distinct independently approved exact PII bundle batch. Contacts are encrypted, chunks bounded, ownership private, and the whole batch transactional.
- PII artifact fingerprints are distinct from the structural batch so the governed workflow can stage both. Maker/checker and executor separation use immutable tenant/user hashes; legacy requests without identity evidence fail closed. Source references support the compiler/sealer maximum of 128 characters.
- Exact replay checks actual targets/links/checkpoints; conflicting learner/guardian identities fail closed. Added synthetic PostgreSQL specifications for authorization, approvals, encryption, atomic rollback, replay/drift, isolation and command guards.
- PR #50 merged at `3d54cd02297daa8e48e144c838430be1c5e02420`. PR Source Quality 37148951809 and canonical Platform Runtime 37148951820 passed (114 tests, 841 assertions); merged Source Quality 37149418188, canonical Platform Runtime 37149418204 and live Dokploy smoke 37149418195 passed. The live checkpoint-70 marker, Laravel `/up` and frontend were verified.
- No real institution PII was imported; controlled import, reconciliation, isolated restore/rollback and role UAT remain pending. Production remains **NO-GO**.

## 1 October 2026 — checkpoint 69 privileged SIS PII sealing boundary

- Added a restricted-data sealing gate for the later Smart School student, household, guardian and enrollment migration stage without committing or executing production PII.
- The sealed bundle is bound to the exact approved structural plan, raw-source fingerprint, target tenant/institution/campus and canonical checksum; student/enrollment coverage drift fails closed.
- Contact values are normalized for the target encrypted fields, lookup hashes and learner identity hashes are derived deterministically, cross-household guardian links and ambiguous contact ownership are rejected, and output is written with mode `0600` for operator-controlled use only.
- Source Quality and Dokploy compose validation passed for this repository checkpoint. Checkpoint 67 remains the latest passed live-staging smoke; checkpoints 68 and 69 still require staging evidence.
- The privileged PostgreSQL PII executor, approved-data execution, reconciliation and rollback proof remain the next SIS migration gates. Production remains **NO-GO**.

This file is the compact human-readable memory of the School ERP + LMS rebuild.
The structured source of truth is `docs/project-memory.json`; use
`node scripts/project-context.mjs` to retrieve only the active module context.

## 28 September 2026 — checkpoint 67 canonical shared-session routes

- Canonical school routes for HR/operations, student care and institutional
  intelligence now render their full connected workspaces instead of the
  reduced generic dashboard projection.
- Web mobile control and release governance now reuse the same authenticated
  School session and discovered tenant/institution/campus context; the duplicate
  manual UUID/credential connection flows were removed from those workspaces.
- Checkpoint 67 live Dokploy evidence passed after merge on commit
  `5a5e1e5258a885f7bc07b858d68a1eb6faaa22ad`: the public release marker matched,
  Laravel `/up` responded and the frontend was reachable. Retained workflow run
  `36448841594` is the current live-staging evidence.
- Source completion still does not authorize production. Approved institution
  data, real providers/devices, authenticated role UAT, security/performance/
  accessibility, backup/restore and the separately approved production cutover
  remain external gates. Production remains **NO-GO**.

## 28 September 2026 — checkpoint 66 staging release evidence

- Frontend builds now derive a deterministic public
  `/.well-known/rektrs-release.json` marker from the machine-readable project
  checkpoint instead of relying on an opaque healthy response to identify the
  deployed release.
- A `Staging live smoke` GitHub workflow waits for the live marker to match the
  expected checkpoint, then verifies Laravel `/up` plus frontend reachability
  and retains checksummed smoke evidence for 90 days.
- The marker is intentionally non-secret and checkpoint-scoped. It prevents an
  older healthy deployment from being mistaken for the current checkpoint when
  Dokploy auto-deployment has not completed.
- Checkpoint 66 was merged to `staging` and the retained live-smoke workflow
  passed the release-marker match, Laravel `/up` and frontend reachability
  checks. Repository gates alone would not have satisfied that claim.
- Approved data, providers/devices, authenticated role UAT,
  security/performance/accessibility, backup/restore and production cutover
  remain external. Production remains **NO-GO**.

## 28 September 2026 — checkpoint 65 LMS course-publication graph integrity

- Course publication now serializes on the course identity and locks the ordered
  section/learning-item graph before publication evidence is calculated.
- Exact publication replay is bound to the original publisher plus course
  fields and canonical section/item values, including item checksums, references,
  metadata and release state; changing a child row without changing its count
  no longer preserves the replay fingerprint.
- Publisher drift, parent checksum drift and in-place learning-item drift all
  fail closed without creating a second publication audit receipt.
- The final Source Quality and PostgreSQL/Valkey gate must pass on this
  checkpoint before merge; provider, object-storage, approved-data and
  authenticated browser/device acceptance remain external.

## 28 September 2026 — checkpoint 64 fee-plan publication exact replay

- Fee-plan publication now permits a retry only when the already-published plan,
  the original independently authorized publisher, the persisted plan graph and
  the canonical request fingerprint all still match.
- A changed amount, line, scope or publisher fails closed and cannot create a
  second publication audit receipt.
- The publication transaction retains advisory serialization and maker-checker
  separation; the final Source Quality and PostgreSQL/Valkey gate must pass on
  this checkpoint before merge.
- Approved fee data, authenticated finance-role UAT, provider/accounting
  fixtures and production cutover remain external acceptance gates.

## 28 September 2026 — checkpoint 63 repository runtime-integrity tranche

- Merged the accepted runtime-hardening slices for workflow/approval, SIS
  migration rehearsal, academics, admissions decisions, finance receipt
  rendering, operational custody/payroll, LMS submission/certificate issuance
  and wellbeing policy/clinic execution.
- Source Quality and the canonical Laravel/PostgreSQL/Valkey Platform Runtime
  gates passed on the merged slices. Operations now binds mutation abilities,
  serializes replay identities and preserves exact legacy retries only when the
  persisted business evidence and original audit key hash still match.
- LMS assignment submission and certificate issuance now serialize absent
  replay identities; certificate issuance also enforces the 16-character
  identity minimum after normalization rather than only at request parsing.
- Superseded Admissions PRs #18 and #19 were closed after the accepted
  replacement (#22) merged. Fee-plan publication and LMS course-publication
  hardening are being rebuilt from current staging rather than merging the
  older diverged branches.
- This checkpoint does **not** promote any module to operationally complete:
  Dokploy staging redeploy/evidence, approved institution data, provider/device
  conformance, authenticated browser/device UAT, security/performance,
  backup/restore and the separately approved production cutover remain external
  gates. Production remains **NO-GO**.

## 27 August 2026 — checkpoint 62 shared-session LMS + communications

- Canonical `/lms` and `/communications` now reuse the one authenticated School
  session instead of asking for a second password or tenant/institution/campus/
  academic-session UUIDs.
- Added a minimum-disclosure `/api/v1/lms/workspace-context` read for the current
  academic context, enabled live-provider references, published certificate
  templates, verified LTI tools, review-ready interoperability packages and the
  authorized discussion-moderation queue.
- Provider secret references, LTI issuer/client/endpoint values, storage paths,
  manifest hashes, author identifiers, raw destinations and provider-message
  identities are deliberately excluded from the browser document.
- Connected course creation/publication/enrollment, optimistic grade recording,
  live-class scheduling, communication campaign creation/approval, package
  review, discussion moderation and certificate issuance now operate from the
  shared School session with no rehearsal fallback on the canonical routes.
- Source Quality and Platform Runtime passed on the implementation checkpoint;
  approved data, official providers/interoperability fixtures, object storage,
  browser/device UAT, security/performance and cutover remain external gates.

## 12 August 2026 — PHP 8.4 migration-loader staging hotfix

- The first Dokploy PostgreSQL/Valkey deployment reached Laravel migration
  discovery, created the migration repository table and then failed closed
  before application migrations ran.
- Root cause was `use RuntimeException;` in six global-namespace migration
  files. PHP 8.4 reports that non-compound import as ineffective and Laravel's
  staging error handler promoted the warning to an exception.
- Removed every affected import, changed the throws to explicit
  `\RuntimeException` references and added a regression test across the full
  migration directory.
- Runtime acceptance remains pending until the corrected `staging` image
  redeploys and the complete migration/health evidence passes.

## 12 August 2026 — private GitHub and Dokploy delivery contract

- Established `asadchoudharry/rektrs-school-erp-lms` as the private source of
  truth, with `main` as the stable baseline and `staging` as the Dokploy
  auto-deployment branch.
- Added a Dokploy-native Compose topology: Traefik owns public HTTPS while an
  internal Caddy gateway on port `8080` routes Laravel and Vinext paths.
- Removed host `80`/`443` bindings from the Dokploy path and baked gateway plus
  PostgreSQL initialization files into images so Git auto-deploy does not rely
  on repository bind mounts.
- Added source-quality/runtime GitHub Actions, generated-secret instructions,
  stable named volumes, owner bootstrap, health-check and backup guidance.
- Runtime acceptance remains unverified until the first Dokploy deployment and
  approved staging evidence complete the external gates.

## 12 August 2026 — checkpoint 61 staging installation bundle

- Added a self-hosted Docker staging topology for `staging.rektrs.com` with a
  single HTTPS origin for the Vinext interface and Laravel API.
- Added secret generation, migrations, queue worker, scheduler, persistent
  PostgreSQL/Valkey/file storage, first-owner MFA bootstrap, health and backup
  scripts.
- Connected workspaces can receive the staging API origin at build time; no
  browser-persisted credential or token was introduced.
- Runtime acceptance, approved legacy-data reconciliation, providers/devices,
  security/performance, restore drill and authenticated UAT remain pending.

## 29 September 2026 — governed SIS academic-structure execution boundary

- Added the dry-run-first Smart School academic-structure executor for program,
  session, class and class-section targets while keeping student/guardian PII
  outside this stage.
- Execution is bound to the exact persisted independent batch-approval evidence:
  the approval evidence checksum must equal the compiled plan checksum. A
  self-consistent but edited plan therefore fails closed.
- Exact replay now hashes stable target identity rather than transient
  create/adopt/replay labels, so the same committed effects reproduce the same
  checkpoint checksum.
- Target tenant → institution → campus hierarchy is validated before execution,
  current-session creation is serialized with a campus-scoped PostgreSQL
  advisory lock, and dependent class/section preflight detects legacy-link
  conflicts before writes.
- Production acceptance remains gated by approved-data execution and
  reconciliation, authenticated role UAT, provider/device evidence,
  security/performance/accessibility, backup/restore and production cutover.

## Product baseline

- Rebuild Smart School 7.2 as a configurable, multi-institution ERP + LMS while
  preserving authorized source rights, existing business workflows and migration continuity.
- Web stack: React/Vinext delivery surface plus Laravel/PostgreSQL/Valkey platform source;
  Flutter remains the mobile client.
- UI direction: clean role-specific dashboards inspired by the supplied admin,
  teacher, student and tablet references; accessibility, responsive layouts and
  evidence visibility take priority over decorative imitation.
- A hosted interface can demonstrate source-connected behavior, but the backend
  remains NO-GO until real runtime, data, provider/device, UAT and cutover gates pass.

## Governing decisions

1. Feature completeness is six-layered: database, writes, reads, connected UI,
   executable runtime and approved data.
2. Work proceeds in complete module verticals. Test totals and source breadth are
   reported as evidence, never as a completion percentage.
3. Security invariants remain mandatory: tenant/institution scope, forced RLS,
   exact replay, server-owned numbers, concurrency locks, maker-checker and audit.
4. Rehearsal rows are always labelled. Connected mode uses an in-memory bearer
   token and does not persist the operator password or token in browser storage.
5. Existing Smart School folders and production migration conventions are preserved.

## Recent immutable checkpoints

| Version | Delivered source milestone |
| --- | --- |
| 45 | Invoice exact replay and server numbering |
| 46 | Payment/gateway replay integrity and server receipts |
| 47 | Admission exact replay and server application numbers |
| 48 | Atomic admission-to-household/student/enrollment conversion |
| 49 | Direct SIS enrollment exact replay and duplicate locks |
| 50 | Promotion, transfer, withdrawal, graduation and readmission integrity |
| 51 | Six-layer Feature Truth and profile-correction maker-checker |
| 52 | Connected SIS directory plus household/duplicate governance |
| 53 | Connected academic structure, lifecycle commands and student/guardian portals |
| 54 | Compact project index plus connected academic teacher/admin reads and commands |
| 55 | Role-scoped admissions/finance reads plus connected operator and family-account commands |
| 56 | Role-scoped LMS/communications reads plus connected student, guardian and teacher portals |
| 57 | Role-scoped HR/operations reads plus connected operational control screens |
| 58 | Role-scoped family/safety/wellbeing reads plus connected minimum-disclosure care workspace |
| 59 | Staff-scoped analytics/AI/extension reads plus connected minimum-disclosure intelligence workspace |
| 60 | User-owned mobile reads, connected web/Flutter adapters and secure device-session vault |
| 61 | Staff-only release reads, connected cutover-governance workspace and remaining-work scorecard |
| 62 | Canonical LMS/communications shared-session workspace and minimum-disclosure operational context |
| 63 | Cross-module PostgreSQL/Valkey runtime-integrity tranche with external acceptance still pending |
| 64 | Fee-plan publication exact replay bound to original payload and publisher |
| 65 | LMS course publication exact replay bound to the locked ordered content graph |
| 66 | Deterministic staging release marker and retained live Dokploy smoke evidence |
| 67 | Canonical shared-session operations/care/intelligence routes plus shared mobile/release session |
| 68 | Governed SIS academic-structure execution with independently approved plan binding, replay-stable receipts, target-hierarchy validation and shared current-session serialization |

## Current program

All nine indexed verticals expose source-connected read boundaries. LMS,
communications, operations, student care and institutional intelligence now use
canonical shared-session workspaces, while web mobile control and release
governance reuse the same discovered School context instead of separate manual
UUID connection forms. Operational acceptance remains incomplete: approved institution data, official provider/interoperability and
object-storage fixtures, authenticated role UAT, security/load/accessibility,
backup/restore and cutover proof remain mandatory. Continue module by module,
then perform the separately approved production cutover only after those gates
pass.

## Checkpoint 72 — connected fresh school setup

Authenticated platform setup now reads the persisted seven-step contract and
records reviewed evidence, requests activation and supports independent approval.
Onboarding schools use dedicated global scoped setup endpoints; ordinary active
tenant/support policy remains unchanged. Safe receipts and refreshed server state
replace local preview activation. Five PostgreSQL HTTP scenarios and transport
tests are added; canonical PR runtime passed (126 tests, 972 assertions),
with Source Quality/build passed (553 tests). Merged runtime/live smoke passed. Production remains
NO-GO, zero modules accepted; owner/browser and native new-data acceptance follow.

Replacement Smart School 7.2 source ZIP and twelve PNG references are available.
The source-reference manifest records archive fingerprint and 196 installer table
definitions; no source SQL/data was executed or imported.

PR #53 merged as `f7f899f31e20bd84524e149b0159a1052b2dd46d` after final-head
Source Quality 37184680040 and Platform Runtime 37184680042. The runtime evidence
verifier bound the pass to PR merge checkout
`353bd7667e907751e81a60f80be30e9212ba0a0b`. Merged canonical Platform Runtime 37184944125 passed 126 tests and 972 assertions,
with the evidence verifier bound to `f7f899f31e20bd84524e149b0159a1052b2dd46d`
and retained artifact 11296118566. Source Quality 37185157645 passed frontend
build, lint, Dokploy compose and all 553 source tests on
`7be44e4ed4a8ca731c607b62dd5f665111ec123c`. Live smoke 37185157637 matched
checkpoint 72 on attempt 1 and passed Laravel `/up` and frontend checks; artifact
11297116118 retains that evidence. Owner accounts, authenticated browser/role,
native new-data, providers/devices, restore and production acceptance remain
pending. No legacy data was imported and no existing database was reset.


### 2026-10-13 — Fresh first-enrollment candidate

Introduced STUDENT and HOUSEHOLD monotonic tenant sequences during new-school provisioning; exposed authorized selectors via academic structure API, OpenAPI and the TypeScript client. Connected SIS UI loads current campus/session/section and generates enrollment with server-owned numbers. Extended synthetic PostgreSQL first-enrollment, replay and unauthorized-read assertions. This checkpoint is a feature-branch candidate until canonical runtime, browser role UAT and Dokploy smoke are accepted. No legacy learner/family records were imported.


### 2026-10-13 — Fresh tenant provisioning exact-replay guard candidate

Added absent-row serialization and actor/request-bound SHA-256 provisioning receipt verification. Existing provisioning keys without verifiable persisted evidence reject changed or unverifiable replays rather than returning another school to a different administrator. Synthetic PostgreSQL regressions cover original retry, mutated payload, cross-operator replay and missing evidence; live staging/production acceptance remains unverified for this candidate.

### Fresh owner MFA workflow candidate

2026-10-13: Added a connected first-owner authenticator setup screen with current Laravel identity services. Linked the invitation-claim and school-login views, and added API-level and source-regression checks. This remains a staging feature candidate pending live browser and provider acceptance.

### 2026-10-13 — User-reported MVP/product gap and first school-facing intake

The user correctly identified that the production Laravel root route still
displayed a control-plane developer placeholder and only platform operators
could create schools. Added a school-facing Laravel/Inertia homepage and
`/start-school` application/status page. Public API saves encrypted owner
contact, consent, idempotency evidence and a one-time tracking-secret hash;
staff-only API can review statuses. No tenant is provisioned by anonymous
intake, and the independent approval boundary remains intact. The resulting
slice is a feature candidate pending exact-head CI, staging smoke and human
browser UAT; the entire SaaS is not a functional self-service MVP.

### 2026-10-13 — Reviewed school application conversion

Added an operator-facing production Laravel/Inertia review queue with platform
credential plus MFA sign-in, review actions and plan-backed native provisioning.
Created a global conversion receipt with a unique tenant reference, actor and
exact-input fingerprints. Only under-review applications can become new empty
onboarding tenants; repeat or cross-operator conversions fail closed. No
independent school self-provisioning or activation claim is made. Pending
source CI/runtime, live Dokploy, owner enrollment and browser UAT.

### 2026-10-13 — Connected active-school Day-One workflow candidate

Production Laravel/Inertia /school/get-started and Dokploy route now link school context discovery, tenant-bound session/campus selection, authoritative academic structure, student roster and new native student+guardian enrollment. Hidden numbering and stable replay keys replace technical form entry. This is post-activation use only; it is not autonomous prelaunch academic configuration or accepted live deployment.

### 2026-10-13 — Owner-led preactivation academic setup candidate

Added onboarding-only credential exchange for the claimed school owner (10-minute strictly bound capability), enforced claimed invitation membership, fresh onboarding tenant and RLS on every request, and reused canonical one-time academic configuration with a dedicated audit action. New /school/academic-setup production page takes owner through year, program, classes and sections; invitation-claim page links there. Normal school APIs and independent activation remain blocked. Unit/HTTP and live CI, authenticated browser and provider acceptance are separate gates.

### 2026-10-13 — User-reported school dashboard failure and enterprise UI candidate

Live owner browser screenshot at `/dashboard` showed `Failed to execute 'fetch' on 'Window': Illegal invocation` and a minimally styled ERP shell. Source investigation identified eight generated TypeScript clients with default browser `fetch` stored as a method and called via `this.transport(...)`, risking an incorrect receiver in Chrome. An isolated branch changes defaults to `(input, init) => globalThis.fetch(input, init)` while retaining injectable test transports and request authorization. Adds an executable browser-receiver regression for SIS, academics, admissions/finance, LMS, operations, care, analytics and mobile.

School dashboard source candidate upgrades REKTRS branding, responsive accessible icon navigation, live-data KPI/hero cards, scoped shortcuts, descriptive loading/retry states and authenticated session controls. Unavailable/unauthorized metrics display an em dash instead of an invented zero; permission-scoped source endpoints remain authoritative. This is not an operationally accepted ERP or proof of live deployment. Required gates: exact-head source/build/runtime, live Dokploy/browser owner role UAT, new-school entered-data acceptance, provider/security/accessibility/restore. Legacy data imports remain disabled; no database reset, cross-tenant authorization changes or production cutover. Unmerged parallel MFA PR #73 stays independent.

### 2026-10-13 — Phase 75: replay-safe MFA and password-discovery lockout — source candidate

The new school owner and administrator must supply an actual verified, non-revoked encrypted tenant TOTP factor for each operational `tenant:access` token. A per-enrollment persisted `last_used_login_step` rejects duplicate six-digit codes under user/enrollment row locks. The ten-minute `pending_mfa` bootstrap remains constrained to authenticator enrollment and cannot read school data. Login failure is audited and respects account lockout. Membership-driven enrollment readiness is checked under PostgreSQL forced RLS.

Review of original draft PR #73 identified two correctness bugs: the password discovery membership projection omitted `user_id` needed to check verified enrollment, and public token endpoints called the TenantModel global scope without a TenantContext. The revised candidate explicitly selects `user_id` and uses `MfaEnrollment::withoutGlobalScopes()` with exact tenant/user predicates inside the activated PostgreSQL RLS scope. A further bug let password-only context discovery reset MFA failure counts; this is removed. School owner/admin authenticator code is required, but the six-digit input is optional for roles without MFA. Root Next/Vinext and Laravel Day-One screens both send the factor. PHP positive/negative tests and a source regression are extended.

**Delivery policy:** the project owner requested direct GitHub merge without GitHub Actions. Merge to `staging` is source promotion only, not runtime acceptance. Independent required evidence remains exact migration completion, authenticated school-owner browser sign-in, MFA replay and lockout on PostgreSQL, fresh enrollment/guardian scope, restore, security/accessibility and Dokploy origin. Accepted checkpoint remains 72, production NO-GO, old Smart School data import disabled. No database reset.


## 15 December 2026 — M3 Cafeteria source delivery

Connected cafeteria catalog and finance-backed order/service workflows to the shared School session. Order eligibility is restricted to an active student enrollment in the selected campus academic session; invoice sequence is selected server-side from the institution's unique active finance sequence. The cafeteria wallet remains explicitly skipped. Runtime verification is recorded only after executed CI evidence.
### M4 — Digital ID workspace and print-view candidate

The isolated Digital ID branch adds a dedicated permission-scoped student/staff workspace, card selection and issue/release/verify/print journeys, exact in-session replay, minimum-disclosure status and an authenticated PDF preview. The targeted Node regression is executed locally; full source/build, Laravel/PostgreSQL runtime and genuine browser/physical print acceptance remain pending. PNG/logo is excluded as an owner dependency. No deployment or module acceptance is asserted.

### M4 — mounted workspace and fresh-school evidence candidate (cycle 1016)

Added an isolated real React/Vite workspace browser runner with synthetic HTTP state, and extended canonical self-service day-one Laravel acceptance through native student enrollment, staff activation, governed document maker/checker, QR release/verification, PDF render/release/download, replay and replacement. Student QR release responses now explicitly disable caching. Seven targeted Node tests and fixture compilation passed; browser launch was blocked by missing Chromium (official download HTTP 403), and Laravel runtime is pending due to absent PHP/Docker. Live owner/device evidence and PNG/logo remain external. No operational acceptance or deployment is claimed.
### 2026-12-11 — Phase 76 fee-assignment replay and scope integrity source candidate

Lane ownership sweep: admissions submit/decision/conversion is already implemented in Laravel and has prior dedicated acceptance work. P2's active branch/PR owns merchant credential/payment bootstrap, not fee-plan assignment. F3 finance-bootstrap has no ahead commits relative to current staging (its branch is already an ancestor); the finance-receipt workflow branch is identical to staging. No active PR/branch owns the fee-assignment replay gap identified in the Phase 5 register.

The unowned slice is the existing `AssignFeePlan` Laravel action. Before this change, a reused tenant assignment key returned any existing assignment without checking the original actor or request, and a simultaneous absent-key create relied only on the unique index. The candidate serializes the tenant/key with PostgreSQL transaction advisory locking, persists a canonical request fingerprint in the existing JSONB evidence (no migration), binds replay to actor, plan/version, family account, tenant/institution/campus/session, student, dates, currency and policy reference, and fails closed for older assignments without a verifiable fingerprint. New assignments lock and revalidate the published plan and active family account, require institution/campus/session/currency consistency, and require a student-specific assignment to reference an active student in the selected family household. Audit evidence carries only the key hash and fingerprint.

Added Pest feature coverage for first create/exact replay, actor and payload drift, legacy unverifiable key rejection, foreign institution/session/account scope, foreign household student rejection, and HTTP 201/200 replay status. **Execution status:** PHP/Pest tests were not run; `container.exec` returned `ClientError` even for `pwd`. GitHub MCP asadchoudharry route remained available; no GitHub Actions workflow was run. No migration or legacy-data import. Operational acceptance remains pending.

### 2026-12-11 — Supervisor cycle 373: bulk fee assignment and subscription proration source work

The lane-ownership sweep found no active PR for fee assignment bulk concurrency or platform subscription proration. P2 payment bootstrap remains merchant-credential work; the open PRs for comms, rewards and sports are separate. M4 Digital ID remains untouched.

Fee assignment: Added an atomic Laravel bulk endpoint for a bounded selection of up to 100 family/student targets. A shared tenant/key advisory-lock service acquires SHA-256 identities in stable order; the batch locks family accounts in UUID order before the published plan; each row reuses the single-assignment exact actor/payload fingerprint and immutable audit. The transaction rolls back all newly created rows if any selected row fails scope/currency/household validation. OpenAPI, TypeScript and Flutter/Dart clients are updated. Pest coverage includes exact bulk replay, all-or-nothing rollback, duplicate-target rejection, HTTP 201/200 and a two-session PostgreSQL advisory-lock probe.

SaaS proration: The Phase 2 source previously used full target-minus-current price for immediate changes and assumed now+one month for next-cycle changes. Added monthly/yearly time-weighted proration using current billing anchor, integer minor-unit quotient/remainder with half-up rounding, signed downgrade credit, stable intent checksum for replay, period-bound evidence and stale-approval rejection. Added an additive migration and ten Laravel Pest cases. The student-fee WFL-020 PreSkool workflow remains selection/month-based; no unsupported student-fee proration rule was invented.

Execution blocker reported to supervisor: container.exec returns ClientError even for pwd and php -v. The connected GitHub account route remains functional for source pushes, but its available tools expose no workflow-dispatch action. Existing Actions minutes policy forbids pushing solely to trigger CI, so no Actions minutes were spent. PHP/Pest and the independent PostgreSQL session probe are written but not executed. Runtime, Dokploy, browser and real tenant-data acceptance remain unverified. No staging/main push, database reset, legacy import or paid service.


### 2026-12-14 — Supervisor cycle 657: phase76 fee assignment and subscription proration

The exact branch is chatgpt/phase76-fee-assignment-replay-20261211, parent tip 49292423cfa52ce80ad5f0fd5b9e37483a3ba4dc. Work remains on this branch only.

Fee assignment source: added bounded (1–100 row) atomic bulk assignment with exact per-row actor/payload replay, stable tenant/key advisory locks, sorted family-account row locks, plan lock, scoped validation, and audit evidence. Added API route/controller, request validation, OpenAPI, TypeScript and Flutter/Dart methods. The single-assignment action now uses the shared lock helper. The Pest file contains 12 cases, including rollback, duplicate target, HTTP create/replay and an independent PostgreSQL lock-session probe.

SaaS subscription proration source: replaced full-price delta with time-weighted monthly/yearly integer-minor-unit calculation, signed downgrade credit, no-overflow anchor-relative billing periods, deterministic half-up rounding, actor-bound request-key replay, one pending/scheduled change per subscription, current published plan-version pricing and stale-approval rejection. Added period evidence migration and 12 Pest cases. The calculated delta is persisted as request/approval evidence only; separate invoice/ledger posting is not included in this slice. Student-fee WFL-020 remains selection/month based; no student-fee proration rule was invented.

Execution blocker: container.exec returned ClientError for pwd, PHP version and /bin/sh probes before any output. The connected GitHub identity remains asadchoudharry; GitHub workflow files contain workflow_dispatch, but the available connector tool catalog exposes no dispatch action. Existing push triggers target only main/staging; a PR into staging would consume Actions and conflicts with the owner's no-Actions-spend direction. No Actions minutes were spent. The branch's existing combined status contains only a failing Vercel check; no workflow run exists for the branch tip. Neither Pest file has executed. Do not claim READY until exact-commit PHP/Pest/PostgreSQL evidence exists.

Static source review for cycle 664 executed 14 read-only assertions and passed 14/14. This is not a Pest or PHP runtime result.


### 2026-12-14 — Supervisor cycle 667: fee-assignment replay fingerprint v2

The fee-assignment request fingerprint is now versioned. New assignments persist v2 stable intent evidence based on tenant/institution/campus/session, actor, assignment key hash, fee-plan ID, family-account ID, optional student ID, dates and policy reference. Mutable plan/account attributes (plan version/status/currency and account status/currency/household) are not part of the retry identity. Thus an exact retry returns the already-committed assignment even if those referenced records subsequently change; a new assignment still passes current published-plan, active-account, currency and student-household validation before creation.

Existing assignment rows without a fingerprint version use the previous v1 fingerprint calculation. Legacy rows with no verifiable fingerprint still fail closed; unknown fingerprint versions also fail closed. Audit evidence now records the fingerprint version. Bulk exact replay was extended to cover changed plan/account state, and coverage was added for v1 compatibility, stable v2 replay, same key in different tenants and mixed existing/new bulk outcomes.

The fee-assignment Pest suite now contains 16 cases. Execution blocker remains exact: container.exec returned ClientError: Encountered exception: caas.internal.errors.ClientError before command output on both Bash and /bin/sh probes. No Pest case was executed. GitHub Actions were not used under the owner's earlier no-Actions direction. See docs/SUPERVISOR_CYCLE_667_REPORT.md.

Cycle 667 read-only source review: 17/17 explicit assertions passed. This is not runtime/Pest evidence; all 16 fee-assignment Pest cases remain unexecuted.


### 2026-12-14 — Supervisor cycle 668: fee-assignment replay edge coverage

Extended FeeAssignmentReplayIntegrityTest.php from 16 to 22 authored cases. Added unknown fingerprint-version fail-closed behavior, same key with a different family account, whitespace-normalized exact replay, duplicate canonical assignment keys in bulk, rejection of batches above 100 rows, and immutable audit metadata fingerprint-version evidence. The action now writes fingerprint version 2 to both assignment evidence and the audit event metadata; the stable-intent method documentation was consolidated.

Execution was retried using container.exec with bash and direct php commands; both returned ClientError before output. Hostinger Direct was searched for a VPS shell/console/command runner, but its available API only exposes VM management and app-specific actions, not arbitrary shell execution. GitHub Actions remain unused under the owner's standing no-Actions direction. All 22 fee-assignment Pest cases and 12 proration Pest cases remain NOT EXECUTED. No runtime evidence is claimed.

Cycle 668 read-only source review: 23/23 assertions passed on the branch candidate. It is not PHP/Pest execution; the 22 fee-assignment cases and 12 proration cases remain NOT EXECUTED.


### 2026-12-14 — Supervisor cycle 671: replay must match immutable audit evidence

FeeAssignmentReplayIntegrityTest.php now contains 23 authored cases. The assignment replay path additionally verifies the original immutable audit event: tenant, action, aggregate type/id, fingerprint version, assignment-key hash and request fingerprint must match the assignment evidence. Legacy v1 audit metadata without an explicit version is treated as version 1; missing, malformed, mismatched or unknown evidence fails closed. The legacy compatibility test now models both the old assignment evidence and old audit metadata. Added a tampered-audit-fingerprint regression test.

Execution remains blocked. container.exec returned ClientError before output for Bash, direct php -v and the earlier /bin/sh probe. GitHub MCP does not expose workflow dispatch; Actions remain unused under the owner's standing no-Actions direction. Hostinger Direct provides no general VPS shell/command operation. FeeAssignmentReplayIntegrityTest.php has 23 authored cases and PlatformSubscriptionProrationTest.php has 12; all 35 remain NOT EXECUTED. No Pest pass is claimed.
