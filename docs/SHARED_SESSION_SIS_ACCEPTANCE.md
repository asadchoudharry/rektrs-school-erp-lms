# Shared-session SIS acceptance boundary

This slice moves the canonical `/students` route onto the existing School session instead of creating a second SIS authentication flow.

Implemented source boundary:
- the canonical School session supplies the tenant, institution, campus, academic session, bearer token and issued abilities;
- the connected SIS workspace reads and writes only through the generated `SisApiClient` already owned by that School session;
- no tenant/institution/campus/session UUID login fields are present in the canonical SIS workspace;
- no sample/rehearsal learner rows are used by the canonical SIS workspace;
- student register/detail, profile corrections, household transfers, duplicate reconciliation, academic structure, lifecycle commands and role-scoped portal view are represented in the connected workspace;
- UI actions are permission-aware, while Laravel authorization, PostgreSQL RLS, version checks, exact replay, maker-checker rules and audit evidence remain authoritative;
- portal self-view is not impersonated for staff accounts that lack `sis.portal.self`.

Acceptance evidence must be recorded against the exact pull-request head. Source Quality must pass before promotion to `staging`. This frontend integration does not by itself establish production readiness or close external provider, device, mobile, data-reconciliation, UAT, security, performance or cutover gates.
