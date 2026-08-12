# Phase 2 tenant onboarding migration map

## Governed mapping

| Source evidence | Target boundary | Rule |
| --- | --- | --- |
| School/company settings | `tenants` + `tenant_onboarding_steps.organization` | Preserve legal/configuration evidence; never retain direct contacts in the setup ledger |
| Language, timezone and currency | `tenant_onboarding_steps.region_locale` | Validate against accepted locale, currency, region and timezone lists |
| Package/license state | `subscriptions`, entitlements and `commercial_contract` step | Map only to published plan evidence; never infer payment settlement |
| Admin account | Identity invitation + `owner_identity` step | Hash recipient; require verified identity and MFA evidence |
| Sessions/classes/sections | `academic_setup` step + Phase 3 structures | Use accepted academic templates and exact relation controls |
| Legacy database/CSV | `tenant_import_plans` + `import_rehearsal` step | Quarantine, checksum, map, dry-run and independently review before activation |
| Launch decision | `tenant_activation_requests` + `launch_readiness` step | Require seven steps, zero blockers and different approval actor |
| Import control totals | `tenant_onboarding_reconciliation_runs` | Match rows, required/completed steps and blockers exactly |

## Do not migrate

- Raw passwords, tokens, private keys, webhook bodies or provider credentials.
- Direct email, phone, CNIC/passport or guardian/student records into setup
  evidence.
- Legacy license-verification or bypass code.
- Client-declared payment success or unreviewed data mappings.
- Duplicate tenant, import, activation or reconciliation keys.

The sample **24-row / 11-control** rehearsal is deterministic evidence only and
is **not ready for production** without approved data, PostgreSQL execution and
authenticated activation approvals.
