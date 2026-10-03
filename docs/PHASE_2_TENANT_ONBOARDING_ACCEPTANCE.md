# Phase 2 institution onboarding and provisioning acceptance

Status: **Fresh SaaS setup runtime passed; current staging gateway blocked; role/browser acceptance pending**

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

Post-merge Source Quality 37154100729 passed. The latest live smoke 37154100698
timed out; its marker requests received zero bytes and retained capture returned
HTTP 504 for both `/up` and frontend (artifact 11285496328). Earlier live passes
are historical, not proof of current reachability. Restore the Dokploy upstream
and rerun live smoke before authenticated owner acceptance. The latest commit
only corrected a source-test assertion; deployment/runtime files were unchanged.

## Runtime gates still required

- Recover current Dokploy staging gateway/upstream reachability and pass live smoke.
- Execute authenticated owner/platform onboarding with cross-tenant, replay,
  concurrency, conflict and out-of-order role/browser journeys.
- Create a new synthetic family/student/enrollment through native workflows;
  use newly entered school data for acceptance, never old database rows.
- Bind required mail, MFA, DNS/certificate and object-storage providers.
- Prove isolated backup/restore and production cutover readiness.

This source-completion checkpoint must not be presented as a live production
school activation, physical database reset, provider or authenticated role-UAT
acceptance. Legacy database import is excluded from the fresh app's acceptance.
