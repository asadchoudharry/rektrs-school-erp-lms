# Legacy migration tooling

The legacy source database is read-only. Migration tooling must never mutate the
Smart School MySQL/MariaDB source and must never commit raw school data,
credentials or direct identifiers to this repository.

## SIS pseudonymous rehearsal projection

`project_sis_rehearsal.mjs` converts a phpMyAdmin Smart School SQL dump into
the minimum pseudonymous Phase 3 structure required by
`reconcile_sis.mjs`.

The projection:

- reads only `sessions`, `classes`, `sections`, `class_sections`,
  `students`, `student_session` and `sch_settings`;
- HMAC-pseudonymizes every legacy ID and admission number with a secret that is
  never written to the output;
- emits no names, email addresses, phone numbers, addresses, photos, passwords,
  tokens or provider secrets;
- preserves class/section and student/session relationships deterministically;
- derives active enrollment from the configured current session,
  `students.is_active='yes'`, and clear leave/alumni flags. Legacy
  `student_session.is_active` is deliberately not treated as enrollment
  status because Smart School current-session queries do not use it;
- writes the generated projection with mode `0600`.

Example:

```bash
mkdir -p artifacts/legacy-migration
export SMART_SCHOOL_PSEUDONYMIZATION_KEY="$(openssl rand -hex 32)"
node tools/legacy-migration/project_sis_rehearsal.mjs \
  /secure/path/smart-school.sql \
  artifacts/legacy-migration/sis-pseudonymous.json
node tools/data-reconciliation/reconcile_sis.mjs \
  artifacts/legacy-migration/sis-pseudonymous.json \
  artifacts/legacy-migration/sis-reconciliation.json
```

Generated projections and reports are local evidence. Do not commit them.

## Review-ready mapping draft

The privacy-safe projection retains only the non-personal academic labels needed
to prepare mappings: session, class and section labels. Session start/end dates
are source-derived with the same `sessionYearDetails(session, start_month)`
semantics used by Smart School.

Generate a review draft before filling target-specific decisions:

```bash
node tools/legacy-migration/build_sis_mapping_draft.mjs \
  artifacts/legacy-migration/sis-pseudonymous.json \
  artifacts/legacy-migration/sis-mapping-draft.json
```

The draft intentionally leaves tenant/institution/campus UUIDs, academic program
identity, class codes/progression and class-section codes/capacities incomplete.
Those are target business decisions, not facts the migration tool may infer.
Source-derived session dates are prefilled but still require institution review.

## Deterministic structural import plan

Before any privileged target write, compile the pseudonymous projection against
an explicit approved mapping:

```bash
node tools/legacy-migration/compile_sis_import_plan.mjs \
  artifacts/legacy-migration/sis-pseudonymous.json \
  /secure/path/approved-sis-mapping.json \
  artifacts/legacy-migration/sis-import-plan.json
```

Start from `sis-import-mapping.example.json`, but do not treat example dates,
codes or capacities as school facts.

The compiler binds the mapping to the exact raw-source SHA-256, target tenant,
institution and campus. It requires exact source coverage for sessions, classes
and class-section joins, one explicit current session, unique class progression
sequences and explicit treatment of standalone legacy sections. The output is
checksum-bound and still contains no direct student identifiers.

A structurally valid plan is **not** permission to write production data. Student
names, guardian contacts and other direct identifiers may enter only the later
privileged migration executor, where they must be encrypted/hashed under the
target tenant controls and reconciled against this plan.

## Governed academic-structure execution

The first target-write stage imports only the non-PII academic structure:
academic program, sessions, classes and class-sections. It is dry-run first and
reuses the approved Import Center batch rather than creating a parallel migration
authority.

Preflight:

```bash
php artisan sis:migrate-academic-structure \
  /secure/path/sis-import-plan.json \
  <approved-import-batch-uuid> \
  <platform-import-worker-uuid>
```

The command prints the exact approved plan checksum. Commit only that same plan:

```bash
php artisan sis:migrate-academic-structure \
  /secure/path/sis-import-plan.json \
  <approved-import-batch-uuid> \
  <platform-import-worker-uuid> \
  --execute \
  --expected-plan-checksum=<checksum-from-preflight>
```

Execution requires the approved SIS template, zero-blocker validation, independent
batch approval, exact source/projection/mapping checksums and matching
tenant/institution/campus context. For this SIS academic-structure stage, the
persisted batch approval `approval_evidence_checksum` must equal the compiled
`plan_checksum`; the CLI preflight checksum alone is not approval authority.
A recomputed or edited plan therefore fails even when its internal checksum is
self-consistent. Existing target rows are adopted only when
every approved field matches exactly; conflicts fail closed. Every migrated or
adopted target receives a `legacy_record_links` receipt bound to the governed
batch. Structure writes and Import Center chunk 1 commit in one database
transaction, so a checkpoint failure rolls the target writes back.

Student, household, guardian and enrollment PII are deliberately not written by
this stage.

## Privileged PII bundle sealing

The next migration boundary accepts direct identifiers only from a secure,
operator-controlled payload outside Git. Before any student/household/guardian
write executor may run, seal that payload against the exact approved structural
plan:

```bash
SMART_SCHOOL_PSEUDONYMIZATION_KEY="<same-secret-used-for-projection>" \
node tools/legacy-migration/seal_sis_pii_bundle.mjs \
  /secure/path/sis-import-plan.json \
  /secure/path/sis-pii-payload.json \
  /secure/path/sis-pii-bundle.json
```

The privileged payload schema is explicit: households, guardians, students,
student/guardian relationships and enrollments. The sealer requires the same
secret that created the privacy-safe projection and verifies every direct
student number against its approved HMAC pseudonym, preventing source-reference
swaps from attaching one learner's PII to another learner's enrollment. It also
requires exact student and enrollment source-reference coverage, binds the
raw-source fingerprint and approved plan checksum, normalizes contact evidence,
derives deterministic lookup/identity hashes, requires exactly one primary
guardian per student, rejects unlinked household/guardian PII, requires active
enrollments to remain open-ended, constrains enrollment lifecycle dates to the
approved academic-session window, and copies target session/section identity
only from the approved non-PII plan.

The output is classified `restricted-production-pii`, contains direct
identifiers and is atomically replaced from a mode-`0600` temporary file so
an existing permissive destination cannot retain broader permissions. It is migration input only:
never commit it, attach it to tickets, paste it into chat, or retain it in CI
artifacts. Sealing validates and binds the PII package; it does **not** authorize
or execute target writes. The privileged database executor remains a separate
maker-checker-controlled stage.

## Production migration contract

The eventual MySQL/CodeIgniter to PostgreSQL migration remains idempotent and
source-read-only. Required execution modes are dry-run, tenant/branch subset,
full, resume/checkpoint, verify and rollback preparation. Legacy identities are
preserved through the migration ledger, while raw direct identifiers are
handled only inside the approved encrypted migration boundary.

## Privileged target execution

`sis:migrate-pii` consumes the sealed bundle only after the structure batch is
committed. Approval records must contain immutable requester/approver identity hashes; legacy records without these require fresh staging and approval. Stage a **separate** governed SIS batch through the existing import
workflow with:

- `source_system`: `smart_school_7_2`;
- `source_fingerprint`: SHA-256 of `sis-pii-bundle-v1|<source_sha256>|<bundle_checksum>` (a distinct artifact identity from the structural batch);
- `source_checksum`: exact sealed `bundle_checksum`;
- `mapping_checksum`: approved structural `plan_checksum`;
- `source_row_count`: sum of the five bundle control totals;
- `chunk_size`: 1–1000.

Require zero-blocker validation with exact counts and the approved template's
schema signature. An independent approver binds `approval_evidence_checksum`
to the bundle checksum and `validation_report_checksum` to its validation.
The executor must differ from the PII approver. Structure approval alone cannot
authorize direct identifiers.

Keep the plan/bundle outside Git. The bundle must be a regular, non-symlink
private file (mode 0600, at most 20 MiB) in operator-controlled storage. Preflight:

```bash
php artisan sis:migrate-pii /secure/plan.json /secure/bundle.json STRUCTURE_BATCH PII_BATCH IMPORT_OPERATOR
```

Add `--execute --expected-plan-checksum=PLAN_SHA --expected-bundle-checksum=BUNDLE_SHA`
only for the exact separately approved batch, after isolated backup/restore
proof and controlled staging authorization. No public upload endpoint is added.

The complete batch is one transaction with bounded, monotonic checkpoint chunks;
late failure rolls back every PII target, link, chunk and audit effect. Contacts
are encrypted at rest. Replay verifies actual targets and private ownership
metadata, preserves target IDs/checkpoints, and rejects missing/drifted data.
Initial imports create owned targets; existing unlinked learners/guardian
contacts require reconciliation rather than automatic adoption. Ownership
metadata retains target IDs, row/bundle hashes and the structure batch for
recovery review; no destructive rollback command is introduced by this stage.

Only counts/checksums are printed. Exception details are suppressed because
database messages can disclose identifiers; use the safe correlation ID.
Source/runtime tests use synthetic learners. Actual institution-data execution,
target reconciliation, restore and authenticated role UAT remain separate gates.

### Exact committed target reconciliation

After the separately approved PII import, an MFA-ready operator with `platform.imports.reconcile` can privately verify the approved bundle against committed targets:

```bash
php artisan sis:reconcile-pii /secure/plan.json /secure/bundle.json STRUCTURE_BATCH PII_BATCH RECONCILIATION_OPERATOR
```

Dry-run writes no receipt. Add `--record --expected-plan-checksum=PLAN_SHA --expected-bundle-checksum=BUNDLE_SHA` to record derived evidence in the existing governed reconciliation ledger and mark the PII batch completed. The operator does not need target-write permission; the PII approver remains excluded from target execution. Scope and approval binding, decrypted-contact equality, all five distinct-target counts, owned legacy links, structure lineage, exact learner relationship coverage and committed chunk checksums must pass first. Outputs and persisted reports contain counts/IDs/checksums only.

Every receipt replay rechecks current targets. Completed-batch import retries also verify the existing graph without writing new rows/chunks. Missing chunks, extra relationships, changed contacts or unverifiable ownership fail closed. The structural batch is not completed by this receipt: its source row controls include later-stage plan rows. The verified target checkpoint identifies committed import effects; it does not prove backup restoration or destructive rollback. Approved institution-data execution, isolated restore/rollback proof and role UAT remain separate gates.
