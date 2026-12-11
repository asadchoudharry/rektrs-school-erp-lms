# Smart School 7.2 source reference — fresh SaaS only

Verified on 4 October 2026 from the replacement upload
`codecanyon-GhgTo3yC-smart-school-school-management-system.zip`.

- Archive bytes: 270569807.
- SHA-256: `ef821b901607eacd48bb83c4aa5705f43e0dbfca5d56e7b775ab4c3d682273ba`.
- Package readme identifies Smart School 7.2.0, main source, the 7.1.0-to-7.2.0
  update, documentation and licensing directories.
- Installer schema declares 196 tables. Inspection used DDL/table/field names;
  no student, guardian, staff, credential or transactional rows were imported.
- All twelve supplied dashboard PNGs are available and decode correctly. Admin
  and teacher dashboard references were visually reviewed for hierarchy and
  reusable role-layout direction; their illustrated totals are not school data.

## Reference boundaries

| Source feature | Native fresh SaaS direction |
| --- | --- |
| `sch_settings` locale, timezone, currency and session settings | Explicit new tenant/institution configuration and academic setup |
| `students`, guardian-related fields and `student_session` | New student, household, guardian, relationship and enrollment workflows with new identities |
| `classes`, `sections`, `sessions` | Native academic structure configured for the new school |
| `online_admissions` | Native application review and enrollment conversion |
| Fee groups and student fee masters | Governed fee plans, family ledger and receipts; no legacy balances |
| Staff and role controllers | New authorized identities and scoped roles; no old passwords or permissions |

The archive stays outside Git. Do not run its installer, SQL inserts, PHP source
or upgrade package against the SaaS database. Use it to understand workflows and
coverage while implementing the existing Laravel/PostgreSQL/React architecture.
The active delivery contract is `docs/FRESH_SAAS_SETUP.md`; legacy import is not
an onboarding or acceptance prerequisite.
