# Phase 2 institution onboarding and provisioning acceptance

## Cycle 451 executable native acceptance

Local canonical acceptance now covers PostgreSQL and authenticated Valkey, persistent worker/scheduler, HTTP, rollback/reapply and synthetic empty-school recovery. Laravel 16/219 passes. No legacy records are imported, and source/restored tenants remain learner-empty. `acceptance/empty-tenant-native-451.json` records proof.

## Cycle 420 timezone and bearer-HTTP acceptance

The PostgreSQL application connection now explicitly uses UTC, including after regional server restores. Fresh-school MFA and self-service Day-One HTTP acceptance pass alongside the empty-school guard and replay tests (16 tests / 219 assertions). A fresh-token/expired-token regression runs against a server configured to Asia/Karachi. Scope and security gates remain enforced; recovery source/target tenants stay learner-empty. See `acceptance/empty-tenant-recovery-420.json` for exact evidence and baseline triage.

## Cycle 367 additional local verification

Native provisioning, owner claim, academic setup and confirmed activation leave learner/family/import tables empty. An actual isolated dump/restore preserves both a completed school and a pending school; wrong/unset tenant scope is rejected as empty-data evidence. Local evidence only: `acceptance/empty-tenant-recovery-367.json`; authenticated browser and production recovery remain separate.


Status: **Fresh SaaS setup runtime and latest live smoke passed; role/browser acceptance pending**

Date: 4 October 2026

## Current fresh-school contract

- New schools always use `fresh_start` and contain no old student or related data.
- Provisioning creates tenant/institution/campus, subscription/entitlements,
  onboarding and audit records; it seeds no learner/family/enrollment rows.
- Seven immutable setup steps apply: organization, region_locale,
  commercial_contract, fresh_database, owner_identity, academic_setup and
  launch_readiness. Provisioning locks the first four.
- Fresh database evidence comes from actual tenant-filtered zero counts; clients
  cannot submit that system-managed evidence manually.
- Owner identity, academic setup and launch readiness complete the setup.
  Activation needs no legacy import plan.
- Request and independent approval both verify exact completed step keys,
  current empty-data evidence and zero blockers. Approval activates tenant,
  institution and campus atomically.
- Fresh tenants reject legacy onboarding plans, Smart School import batches and
  privileged SIS executors, including after activation. New records are created
  through native school workflows after activation.
- Historical onboarding runs retain their original contract; no data/database
  is copied, deleted or reset.
- The SaaS Admin **Institution setup command center** is a source preview.
  Local UI state is not proof of authenticated activation.
- Five existing onboarding tables retain forced PostgreSQL RLS. Public operation
  signatures are unchanged; setup mode is persisted server-side.

## Evidence and remaining acceptance

The initial checkpoint-71 implementation passed Source Quality 37152704611 and
canonical Platform Runtime 37152704676 (121 tests, 883 assertions; verified PR
merge-checkout artifact 91c8a58c6f7718068a016d7bb164981faf1a1f78). Final head 925fd9913c2f2404170d14c821e7c1e3fda11af7 passed Source Quality
37153142243 and canonical Runtime 37153142174 (121 tests, 883 assertions;
artifact b6efa311ed5417fe42f7a34692cc1891911de45e). Merged commit
60bfa163548b8bd5e4245d618d1bc8e13ac40641 passed Source Quality 37153460056
and live Dokploy smoke 37153460033; merged canonical Runtime 37153460064
also passed (121 tests, 883 assertions), with verified artifact commit
60bfa163548b8bd5e4245d618d1bc8e13ac40641.
Seven new runtime scenarios cover activation without import, empty startup,
legacy exclusion, system-managed evidence, exact setup keys, readiness drift and
unauthorized identity. Provisioning replay remains covered by its API tests.

Post-merge Source Quality 37154100729 passed. Live recheck 37154100698
timed out; its marker requests received zero bytes and retained capture returned
HTTP 504 for both `/up` and frontend (artifact 11285496328). Subsequent follow-up
99fc96a4d541ab8bb4a535b710c89568f99caeb2 passed Source Quality 37155671428 and
live smoke 37155671408: the marker matched on attempt 3 and `/up` plus frontend
were healthy (artifact 11285906532). Reachability is recovered; the VPS upstream
root cause remains unverified. No runtime/deployment configuration changed.

## Runtime gates still required

- Execute authenticated owner/platform onboarding with cross-tenant, replay,
  concurrency, conflict and out-of-order role/browser journeys.
- Create a new synthetic family/student/enrollment through native workflows;
  use newly entered school data for acceptance, never old database rows.
- Bind required mail, MFA, DNS/certificate and object-storage providers.
- Prove isolated backup/restore and production cutover readiness.

This source-completion checkpoint must not be presented as a live production
school activation, physical database reset, provider or authenticated role-UAT
acceptance. Legacy database import is excluded from the fresh app's acceptance.

## Connected platform fresh-school setup (checkpoint 72)

`/platform-admin` reuses the existing MFA-verified global operator session. Select
an onboarding school to read its persisted seven-step contract and current
readiness. The console records reviewed owner identity, academic setup and launch
readiness evidence, submits a stable-key activation request and lets a separate
permitted actor approve it. Every successful action reloads server state; an
unconfirmed action requires refresh before another write. It does not create an
owner account, enroll MFA or configure academic records automatically.

New scoped routes under `/api/v1/platform/tenants/{tenant}/fresh-setup` provide
`steps`, `activation-requests` and `activation-requests/{request}/approval`.
The existing tenant-access resolver permits active schools only and requires a
support session for ordinary platform access; it therefore cannot bootstrap an
onboarding school. These global setup endpoints derive tenant scope from the
route, activate forced PostgreSQL RLS, reuse authorized transactional domain
actions and clear scope in `finally`. They do not change normal tenant/support
access. Historical contracts are read only here.

Safe detail exposes required/completed keys, empty-data verification, readiness
and permitted actions; no evidence fingerprints, actor hashes or personal rows.
Distinct pending activation requests are blocked under the existing run lock;
exact same-key retries replay. The requester cannot approve. Before activation,
reads and approvals recheck actual empty records; after activation newly created
records are allowed and legacy imports remain blocked.

Five new PostgreSQL HTTP scenarios cover the full operator/independent-approval
journey, permissions and MFA, cross-school requests with spoofed headers,
readiness drift, tenant identities and immutable system-managed evidence.
TypeScript transport tests verify stable retries, encoded scope and bounded error
messages. Canonical PR runtime/build passed (126 tests, 972 assertions; 553 source tests).
Merged runtime and checkpoint-72 live smoke passed; authenticated browser/owner and native new-data acceptance remain
separate requirements. The SaaS preview now links to the authenticated console
and cannot simulate an activation locally.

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

## Checkpoint 73 candidate (feature branch; not yet accepted)

- Implemented a provisioned-owner-only invitation endpoint in the authenticated platform setup context and an invitation claim endpoint that does not trust a caller's `X-Tenant-ID`.
- Claiming uses a single-use 256-bit invitation token, matching recipient hash, current password verification for existing accounts, a strong new-account password policy, locked onboarding-run/claim rows, hashed token storage, audit evidence and forced tenant RLS.
- Real owner identity and pending-MFA tenant membership are created before activation. Direct `owner_identity` evidence submission is rejected. Activation readiness checks the live claimed owner state and exact checksum instead of accepting an arbitrary submitted hash.
- Connected Platform Admin can issue the one-time owner handoff. Additional HTTP tests cover positive claim, exact rejection of forged evidence, reuse, redirected emails, wrong tenants and empty learner/family state.
- **Verification outstanding:** canonical Laravel/PostgreSQL/Valkey tests, Source Quality, connected end-user claim UX, official mail delivery, owner MFA, academic forms, browser UAT and live Dokploy staging smoke. Production stays NO-GO.

## Checkpoint 74 candidate — native academic onboarding and launch preflight

- Scope: only newly provisioned `fresh_start` schools. A claimed owner identity is required before creation of the initial academic session, program, classes and campus sections.
- Platform Admin exposes real validated configuration inputs and server-owned internal launch verification. The old manual fresh academic and launch evidence endpoints reject these submissions.
- Native records are created transactionally under route-selected forced tenant RLS. A locked step binds checksum to current row values; changed-input replay and academic drift block activation.
- Internal preflight includes owner identity, academics, fresh zero-data, commercial contract and blocker checks. External invitation-mail, provider, device and browser acceptance are NOT implied.
- Activation request fingerprint is server-derived, with separate authorized reviewer for approval. No legacy students, households, guardians, enrollment data or SQL dumps are migrated.
- **Feature branch only:** Source Quality, canonical Runtime, role/browser UAT, physical staging deployment and product acceptance are still pending. Keep project checkpoint and release NO-GO unchanged.

### Fresh owner MFA workflow candidate

13 October 2026: School owner MFA candidate. After the invitation claim and school activation, owner can configure an authenticator at /school-owner/mfa and obtain recovery codes. The login remains restricted before verification. Browser, provider, live staging, accessibility and recovery testing are not yet accepted. No legacy learner records are needed.

### Application-to-provisioning review candidate — 13 October 2026

Platform operator signs in with MFA, reviews a public school application,
chooses a valid active plan and invokes `POST /api/v1/platform/school-applications/{application}/provision`.
The server derives school name, campus and owner email from encrypted intake,
serializes the application state and invokes canonical fresh provisioning in
the same database transaction. It saves a unique tenant association and
conversion fingerprints, rejecting conflicting actor/payload replays.
The public applicant receives only a bounded status. The tenant remains in
onboarding, with no student/guardian/family rows or legacy import. Owner
invitation, secure delivery, academic setup and independent activation remain
the next operational requirements. Browser, provider and live Dokploy evidence
are not yet accepted.

### Post-activation school Day-One candidate — 13 October 2026

School owner/registrar can use production /school/get-started to choose active authorized campus/session, inspect setup and add a first newly entered student and guardian without UUID inputs. Pre-activation academic setup still requires existing platform workflow, claimed owner and independent activation. Autonomous school prelaunch setup remains an open MVP blocker; no middleware bypass or old Smart School record import.

### Owner self-service before activation — 13 October 2026

A newly invited owner claims the one-time invitation, then follows /school/academic-setup?school=<tenant> to enter initial session, program, classes and sections using a dedicated 10-minute onboarding credential. Every request checks onboarding tenant status, verified claimed identity, pending_mfa membership and tenant-specific capability; no tenant:access token. Domain action rechecks scope and retains one-time immutable evidence/replay. Launch readiness and independent activation are not delegated to the owner. Test, browser, email/provider, Dokploy, restore and per-login MFA acceptance remain separate.
