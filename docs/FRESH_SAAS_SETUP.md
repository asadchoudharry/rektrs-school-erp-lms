# Fresh SaaS school setup

The application starts new schools with a fresh tenant scope. Never import old
students, households, guardians, relationships or enrollments. Supplied legacy
files describe features/schema only. No real legacy school data has been imported.

Use normal Laravel schema migrations for a new PostgreSQL database. Provision
the platform owner through the existing MFA/bootstrap workflow, then create a
school through the authorized platform tenant endpoint. Provisioning creates
only its tenant, institution, campus, subscription, entitlements, onboarding
evidence and audit records. No learner or family records are seeded.

New onboarding runs use `data_setup_mode=fresh_start`. Seven steps apply:

1. Organization — generated during provisioning.
2. Region and locale — generated during provisioning.
3. Commercial contract — generated during provisioning.
4. Fresh database — server verifies zero learner/family/enrollment/import rows.
5. Owner identity — authenticated operator records verified setup evidence.
6. Academic setup — configure the new school's sessions/classes/curriculum.
7. Launch readiness — record operational ownership and current readiness.

Fresh-database evidence is system generated and cannot be supplied manually.
Activation request and independent approval recheck exact completed step keys,
zero blockers and current empty-data evidence. No legacy import plan is needed.
After activation, create new records through native admissions/enrollment and
other authorized workflows. Normal ongoing school records do not need to remain
empty. Legacy onboarding plans, Smart School import batches and privileged SIS
executors reject fresh tenants, including after activation.

Historical onboarding rows retain their previous contract; the migration does
not convert, delete or copy their data. No database/volume is dropped or reset.
The SaaS Admin setup card is a source preview, not proof of authenticated
activation. Canonical runtime, live Dokploy smoke, owner/role browser acceptance
and recovery evidence must be reported separately. Production remains NO-GO
until its required gates pass.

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

## Checkpoint 73 candidate — owner identity claim (unverified feature branch)

The owner email supplied during provisioning is permanently bound to a one-time fresh-owner invitation. A verified MFA-ready platform onboarding operator issues the claim under the selected tenant's forced-RLS scope. Token plaintext is disclosed once to the operator for delivery through a verified private channel; it is stored only as a hash and cannot be reissued on replay. Mail delivery is **not implemented or verified** in this candidate.

The recipient uses the anonymous, rate-limited `/api/v1/auth/fresh-school-owner/claim` operation, with a matching tenant ID, invitation ID, 256-bit token, email, name, and strong password. Existing users must also verify their current password. A newly claimed owner becomes a verified identity with a `pending_mfa` tenant membership and no active school authority. The `owner_identity` step is created by the server in the same transaction; operators cannot upload its arbitrary checksum.

Activation readiness revalidates accepted invitation, verified user, membership status, and the exact server-issued owner identity checksum. Independent approval remains required; initial tenant access is not granted before school activation. MFA enrollment, real mail provider, end-user onboarding UX, real academic setup forms and authenticated UAT remain pending. **Do not mark this candidate accepted or deployed until canonical runtime and production-like external gates pass.**

### Production owner interface candidate (feature branch, not deployed)

Laravel/Inertia exposes `/school-owner/onboarding`, backed by `apps/platform/resources/js/pages/fresh-school-owner.tsx` and `resources/js/lib/owner-onboarding-api.ts`. Flow: claim provisioning-bound single-use invitation, await independent school activation, sign in to a 10-minute MFA-only bearer token, enroll TOTP, verify challenge and display one-time recovery codes. Do not treat the root review surface as the production entrypoint. Tokens, password and recovery codes are not written to browser storage. The integration needs canonical run, live Dokploy UAT, provider/email-delivery evidence and role/browser checks before acceptance.

### Checkpoint 73: encrypted tenant MFA implementation (feature candidate)

The actual Laravel/Inertia school-owner onboarding entry point is `/school-owner/onboarding`. A concrete `MfaChallengeBroker` supports TOTP with Laravel authenticated encryption of the enrollment secret, a bounded one-time `otpauth://` disclosure and server-side credential verification. `mfa_enrollments.secret_reference` is widened to TEXT, preserving all existing data and forced PostgreSQL RLS. Rolling back the column width may fail safely when encrypted references exceed the former 180-character limit; never truncate secrets. Protect `APP_KEY` and perform key-rotation checks with active encrypted enrollments.

The workflow serializes begin/verify updates on the tenant membership lock. Previously verified MFA cannot be overwritten by a new enrollment, and successful verification issues a recovery-code set once; replay returns no new codes. Unsupported WebAuthn fails closed until a real provider is implemented. The owner can return to the page after activation or retry safely after an expired MFA-only token, without browser persistent storage. Source, canonical runtime, authenticated browser UAT, official invitation/email delivery and live Dokploy release verification must be independently accepted.

### Dokploy owner route boundary

The gateway forwards `/school-owner/onboarding` and `/build/*` to the Laravel app (Inertia SSR shell and compiled Vite assets). The Vinext frontend remains responsible for other application pages. Deployment must prove the owner route returns its actual Inertia page and its compiled assets, not just a generic frontend 200 response; the normal checkpoint marker and Laravel `/up` cannot prove this new route alone.

### Checkpoint 74: native academic configuration and launch preflight (candidate, not deployed)

Use the selected onboarding school in `/platform-admin`. After the actual owner account is claimed, configure the starting academic year, one school program, 1–12 classes and 1–4 sections per class with optional capacities. Submission creates native `academic_sessions`, `academic_programs`, `academic_classes` and `academic_sections` rows under the selected tenant's forced PostgreSQL RLS scope. Campus and institution retain `onboarding` until independent approval; ordinary academic APIs still require `active` tenants. Owner, students, households, guardians and enrollments are not seeded.

A DB transaction and locked onboarding run protect replay and concurrency. The first valid configuration records its server-generated checksum; exact same-input retries replay while new/changed configurations or pre-existing rows fail closed. Launch preflight separately verifies owner claim, actual native configuration, empty fresh data, commercial contract and blockers, with bounded status and no raw evidence exposed in the UI. Activation request computes its readiness digest server-side; a different MFA-ready platform operator must independently approve. Provider/email/DNS, device/browser and production readiness are separate acceptance gates, not covered by the internal preflight.

No existing tenants, volumes, legacy records or credentials are reset. The candidate is not accepted until exact-head source, canonical PostgreSQL/Valkey runtime, fresh-new-school UAT and live Dokploy gates pass.

### Single Platform Super Admin review for fresh SaaS schools — checkpoint 75 candidate

Customer-intended SaaS sequence: school self-registers with unique email and verified ownership, selects its plan, pays if required, completes the fresh school setup, and waits for the **single** MFA-verified Platform Super Admin to approve activation. The same platform admin may submit and approve a `fresh_start` activation request only after explicit confirmation and live server readiness revalidation. This differs from historical legacy/governed onboarding, for which maker-checker still applies. Approval is tenant-scoped, transaction-locked, audited and bound to a server-generated evidence digest. A school owner is not granted Platform Admin rights.

**Commercial gate remains incomplete:** current onboarding provisions a QA trial via a privileged platform actor. Neither public tenant self-registration, payment gateway, signed webhook, provider receipt verification, refunds nor paid entitlement gating are live in this slice. Do not activate production paid subscriptions based solely on the current `trialing` status; payment confirmation must be persisted and verified before access. A fake checkout success must never create a paid subscription.

## First native student after fresh activation (feature candidate)

New tenants now receive STUDENT and HOUSEHOLD sequence configuration with no imported learner or family records. Registrars with enrollment permission receive sequence IDs through the institution-scoped academic structure read; read-only users receive null selectors. The connected SIS form loads the current campus session and class sections from the API and does not ask staff to enter technical IDs. An integration regression covers authorized first family/student creation, replay, roster and denial for a read-only role. All changes remain unaccepted until exact-head CI, Dokploy origin health, authenticated browser role UAT, provider and restore evidence pass. The feature does not migrate or reset existing school data.

## Exact-replay provisioning hardening (candidate)

Fresh tenant provisioning now obtains a transaction-scoped PostgreSQL advisory lock for each provisioning key before looking for its durable receipt. On first success the tenant-scoped provisioning audit saves a SHA-256 fingerprint of the exact validated request and invoking platform operator. A retry returns the existing school only when both match. Different school/owner/plan/campus details, a different operator, an incomplete receipt, or a historical receipt lacking exact-request evidence fail closed without creating additional tenant data. No raw owner email or input payload is stored in the fingerprint. This does not change existing school records or import Smart School learner/family data.

The PostgreSQL test covers exact replay, reordered request keys, mutation rejection, cross-operator reuse, missing evidence and continued empty learner/family tables. This is source-level acceptance only; live Dokploy and role/browser UAT remain separate release gates.

## Fresh school owner authenticator (candidate)

The connected owner setup page `/school-owner/mfa` uses existing school-context discovery, time-based authenticator enrollment and recovery-code verification. It guides an invited owner through setup after school activation, then requires a new normal school login. The page provides a manual authenticator key, confirms the six-digit code, and displays recovery codes once. A newly created tenant still begins with empty students, families and enrollments.

PostgreSQL tests cover restricted initial access, authenticator verification and post-setup school access. Source checks and browser/device testing are independent gates. Provider delivery, live staging health, accessibility and restore acceptance remain outstanding. This feature is not yet production-ready.

## School-facing application intake — source candidate (2026-10-13)

The Laravel/Inertia production homepage now points schools to
`/start-school`. An unauthenticated applicant can submit minimal new-school
details without a platform-admin login, receive a one-time private tracking
key, and check recorded status. Contact details are encrypted, public routes
are throttled, and exact-repeat keys prevent duplicate intake records. A
verified platform operator can review applications through protected endpoints.
No school, student, family, subscription, account or invitation is automatically
created by a public application; independent activation and owner verification
remain mandatory.

This is a real *application intake MVP slice*, **not an end-to-end self-service
SaaS activation MVP**. Operational owner-driven academic setup, provider email
verification, trusted application-to-provisioning conversion, normal school
dashboard and real browser acceptance remain future work. Do not call the
product customer-ready. No Smart School student or related data imports.

Dokploy Caddy now routes `/` and `/start-school` to production Laravel/Inertia; `/dashboard` continues to the connected frontend. Public health smoke probes both entry points. The Docker image must be rebuilt and live Cloudflare access restored before this navigation is considered available.

### Reviewed application to new school (source candidate, 13 October 2026)

The production platform route `/platform/applications` now offers MFA-verified
operator sign-in and a connected application queue. An authorized operator can
mark a submitted application under review, choose an active plan and school
slug, and convert it with a reviewed acknowledgement. The conversion uses the
**existing** `ProvisionTenant` service and locks the global intake row in one
database transaction with a durable actor/request fingerprint. A successful
conversion links one application to one fresh `onboarding` tenant; repeat
requests are accepted only for the same actor and exact conversion fields.

The new school still starts with zero student, guardian, household, enrollment
or import-plan records. A conversion is **not activation, owner invitation,
verified email, paid subscription or approval**. Platform fresh-school setup
and independent activation remain mandatory. The console keeps its platform
bearer token in component memory only, never browser storage. Live Dokploy
and authenticated device/browser user acceptance remain separate release gates.

### Connected activated-school first-student workflow (source candidate, 13 October 2026)

Production Laravel/Inertia /school/get-started uses existing school-context discovery and authenticated APIs. Owner/registrar with an active tenant membership selects school/campus, then reads current academic session, classes/sections, student/household numbering configuration and roster from Laravel. The form collects a newly entered student plus guardian with technical IDs hidden and server-owned; native EnrollStudent remains the replay-safe write authority and server receipt drives success. This does not import legacy learner/family data or permit pre-activation school login. Prelaunch academic setup remains platform-governed. Browser/device/UAT, tenant MFA login enforcement, live Dokploy/Cloudflare, provider and restore evidence still block production acceptance.

### Claimed-owner initial academic setup before activation (source candidate, 2026-10-13)

After claiming the platform-issued, one-time school invitation, the new owner can navigate to /school/academic-setup without entering a tenant UUID. That production Laravel/Inertia page asks for the owner's own email/password and requests a 10-minute capability restricted to onboarding:academic-setup and one specific onboarding tenant. The normal school token path and tenant:access remain unavailable before activation. A fresh claimed owner may configure one initial academic year, program, up to 12 classes and four sections per class through the canonical ConfigureFreshSchoolAcademics action under forced tenant RLS. A matching replay returns the stored step, and mismatched configuration is rejected. The UI shows server-backed completion state, not a simulated activation. Platform still handles launch preflight and **independent** approval; per-login MFA for operational school access is separate. Live Dokploy, email/invitation provider trust, browser/keyboard/RTL QA and restore gates remain pending. No old Smart School students, guardians or households are imported.
