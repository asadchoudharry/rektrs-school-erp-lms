# Cycle 451 — canonical Docker-free empty-tenant verification

Status: READY FOR VERIFICATION. Branch: `chatgpt/empty-tenant-restore-367`.
Parent: `c2e632dbb5df48a3615fd8dbad1f509eb8064967`. No staging/main changes or deployment.

## Delivered code

The existing canonical `scripts/runtime-acceptance.sh` selects Docker when
available and the native backend when Docker is absent. `RUNTIME_BACKEND` may
explicitly select either backend. Invalid values fail. The same
`scripts/verify-runtime-evidence.sh` validates both contracts. The Docker image
contract and production-promotion checks remain intact; native evidence records
actual executable hashes and explicitly identifies local synthetic acceptance.

Native execution creates an isolated SCRAM-authenticated PostgreSQL cluster,
real authenticated Valkey, a persistent Laravel queue worker, a persistent
scheduler and a live Laravel HTTP server. It verifies PING, HTTP 200, a dispatched
job's durable processed receipt, scheduler inventory and execution, migration
rollback/reapply, exact forced RLS and native school onboarding. Services and
cluster are removed after acceptance. No existing database or provider is used.

`empty-recovery-exclusions.json` explicitly scopes the previously recorded 10
cross-module source assertions and 10 lint diagnostics. All source tests and
full lint execute. Only exact known names/locations with unchanged test and
assertion-owner hashes are excluded for this profile; new failures or changed
excluded code fail. Global full-platform test/lint commands are not weakened.

## Executed canonical gate

```bash
PATH=/workspace/scratch/dfc356a8e5eb/runtime-debs/bin:$PATH \
RUNTIME_EVIDENCE_DIR=/workspace/scratch/dfc356a8e5eb/c451-final \
  bash scripts/runtime-acceptance.sh
bash scripts/verify-runtime-evidence.sh \
  /workspace/scratch/dfc356a8e5eb/c451-final c2e632dbb5df48a3615fd8dbad1f509eb8064967 local
```

Both commands exited 0. Root build/artifact, Laravel production build,
TypeScript, Pint, Larastan and scoped source/lint passed. Source results:
620 executed, 610 passed, 10 exact
unchanged profile exclusions; zero skipped/cancelled. Lint: 10 exact unchanged
profile exclusions, zero unscoped errors. New negative tests are included.

Laravel: 16 passed / 219 assertions. Real synthetic backup/restore: 1703
ms, 396 exact forced-RLS tables, non-superuser/non-BYPASSRLS `school_app`, source
and restored learner/family/import counts zero, stable receipts and replay.
Real Valkey PING, persistent worker processed receipt, scheduler and HTTP all
passed. Native service executables are SHA-256 bound; no container/image
identities are fabricated. Process and cluster cleanup passed.

Eight adversarial evidence cases were rejected, including rechecksummed forged
production acceptance, worker receipt, role bypass, omitted tests, unscoped
failure, executable drift, checksum tamper and stale commit. New scope tests
also reject changed assertion owners and changed excluded tests. Docker is no
longer a blocker to this canonical local profile. Physical production recovery,
external providers and live deployment are separate acceptance scopes.

Compact evidence: `docs/acceptance/empty-tenant-native-451.json`. The final exact
pushed commit is rerun after the single batched push; no CI minutes are used.
