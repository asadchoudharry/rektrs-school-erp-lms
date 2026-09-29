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

## Production migration contract

The eventual MySQL/CodeIgniter to PostgreSQL migration remains idempotent and
source-read-only. Required execution modes are dry-run, tenant/branch subset,
full, resume/checkpoint, verify and rollback preparation. Legacy identities are
preserved through the migration ledger, while raw direct identifiers are
handled only inside the approved encrypted migration boundary.
