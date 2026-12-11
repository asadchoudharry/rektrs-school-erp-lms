# Implementation gap register

Updated: 13 September 2026

This register is execution-focused. It lists the remaining engineering and acceptance gaps after verified runtime hardening of Data Quality, Configuration/Numbering, Integration/API/Webhooks and Unified Workflow/Approvals.

## Verified runtime-hardening baseline

- Data Quality: runtime hardening merged to `staging`.
- Configuration / Master Data / Numbering: runtime hardening merged to `staging`.
- Integration / API / Webhooks: runtime hardening merged to `staging`.
- Unified Workflow / Approvals: runtime hardening merged to `staging`.
- SIS direct enrollment, lifecycle transitions, profile correction, household/duplicate governance and portal identity already have PostgreSQL feature coverage in the shared runtime gate.

## Remaining engineering sequence

1. SIS migration rehearsal replay integrity and approved-data reconciliation.
2. Academics: attendance, timetable/substitution, assessments, marks/result publication, report jobs and curriculum-quality runtime gaps.
3. Admissions/Finance: admission conversion, fee plans, invoice/payment/ledger, receipt/export/provider sandbox and approved-data reconciliation.
4. LMS/Communications: assessment/live-class/SCORM/xAPI/LTI/channel delivery, object storage, provider conformance and role UAT.
5. HR/Operations: HR/payroll, library, transport, hostel, procurement/assets, visitors/service desk, wellbeing and campus-safety runtime/device/provider gaps.
6. Family/Safety/Wellbeing: consent, restricted disclosure, clinic/referral, safeguarding and reunification evidence-heavy journeys.
7. Analytics/AI/Extensions: approved aggregate reads, provider bindings, adversarial AI/extension runtime and fairness/drift controls.
8. Flutter: device trust, secure storage, push, sync/degraded-network, accessibility/RTL, signing/store acceptance.
9. Migration/Release: approved Smart School snapshot import, exact reconciliation, backup/restore, security/load/WCAG, authenticated UAT and cutover/rollback.

## Non-code external gates

The following cannot be marked complete from repository source alone and must remain fail-closed until real evidence exists:

- approved sanitized Smart School / institution data snapshots;
- production or official sandbox provider credentials and callbacks;
- physical-device and store acceptance for Flutter;
- authenticated stakeholder UAT by role;
- backup/restore and disaster-recovery proof;
- security/performance/accessibility acceptance;
- production VPS/Dokploy cutover and rollback evidence.

Production posture remains **NO-GO** until all required evidence is accepted.
