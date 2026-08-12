# Configuration and master-data migration map

| Legacy Smart School source | Governed target | Migration rule |
| --- | --- | --- |
| `sch_settings` | `tenant_configuration_sets` + `tenant_configuration_versions` | Split institution, locale, academic, portal and formatting concerns into schema-bound sets; hash raw source evidence |
| `payment_settings` | Integration profiles plus finance configuration | Move credentials to secret references; retain only non-secret tax, currency, receipt and provider-choice values |
| ID auto-generation settings | `tenant_number_sequences` | Convert prefixes, padding and reset rules into one versioned sequence per tenant scope |
| Existing admission/staff/invoice/receipt numbers | `tenant_number_allocations` | Preserve every issued identifier and aggregate link; never renumber or reuse |
| Status/type/relation lookup tables | `tenant_reference_catalogs` + `tenant_reference_values` | Preserve stable codes, map localized labels, effective dates and selectability |
| Campus/module overrides | `tenant_configuration_scope_overrides` | Resolve explicit hierarchy and require expected-version plus maker-checker evidence |
| Runtime `.env` and worker configuration | `tenant_configuration_drift_receipts` | Compare checksums only; do not copy secrets or promote observed values |
| Configuration change logs | `tenant_configuration_audit_receipts` | Pseudonymize actor identity and preserve exact evidence checksums |

## Import order

1. Register schemas and scope hierarchy.
2. Stage configuration sets and immutable versions.
3. Preview affected records and resolve every blocker.
4. Approve through the Unified Workflow Center.
5. Import stable reference catalogs and values.
6. Import number sequences, then every historical allocation.
7. Reconcile counts, versions, codes and next values.
8. Publish in sandbox, prove consumers and short-lived drift receipts.
9. Repeat in production only after authenticated go/no-go approval.

Do not migrate raw passwords, tokens, API keys, private endpoints or provider
credentials. Replace each with a governed secret reference through the
Integration Center.

The sanitized sample is evidence of source logic only and remains
`ready_for_production: false`.
