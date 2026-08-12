# Evidence-gated delivery roadmap

| Phase | Outcome | Entry gate | Exit evidence | Current |
| --- | --- | --- | --- | --- |
| 0 | Source, parity, API, database, Flutter, secret and license audit | Supplied evidence | Reproducible catalogs, risks, ADRs and first slice | **Complete for authorized sources** |
| 1 | Laravel 13/React foundation, tokens, CI and local runtime | Phase 0 source evidence | Clean install, locked dependencies, tests and containers | Source baseline **in progress**; runtime pending |
| 2 | Control plane, tenancy, onboarding, identity and authorization | Phase 1 executable | Provisioning, activation, MFA/RBAC, billing, entitlements, operations, security and complete tenant data lifecycle | Planned source controls implemented; runtime/provider/data evidence pending |
| 3 | Academic foundation and SIS | Tenant/identity accepted | Session/class/student/guardian/enrollment and safe year transition | Lifecycle plus Academic Year Rollover Control Center **source complete**; runtime/concurrency/approved-data reconciliation pending |
| 4 | Curriculum quality, attendance, timetable, exams and reports | Academic structures accepted | Curriculum-to-evidence plus governed assessment/output slices; runtime/RLS/render/reconciliation gates pending | Source controls implemented; runtime acceptance pending |
| 5 | Admissions, fees, payments and finance | Ledger ADR accepted | Reconciled money workflows and receipts | Source-completion slice **in progress**; runtime/provider reconciliation pending |
| 6 | LMS, live class and communications | API/event contracts accepted | Course-to-certificate and family-engagement slices | Source controls implemented; runtime/conformance reconciliation pending |
| 7 | Operational modules | Shared services stable | Operational persona UAT | Source controls implemented; runtime/device/provider reconciliation pending |
| 8 | Analytics, AI and advanced packs | Governance/privacy gates | Evaluated tenant-safe extensions | Source controls implemented; runtime/evaluation/provider reconciliation pending |
| 9 | Flutter rebuild | Stable OpenAPI | Android/iOS/offline/push evidence | Source controls implemented; device/store evidence pending |
| 10 | Migration, hardening and cutover | Core slices accepted | Reconciliation, security, WCAG, load, DR and UAT | Import, Document and Academic Year Rollover control centers source complete; real runtime and cutover evidence pending |

No phase is marked complete from UI or unexecuted source alone.
