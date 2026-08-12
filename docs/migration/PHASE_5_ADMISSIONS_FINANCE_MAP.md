# Smart School 7.2 → Phase 5 admissions and finance map

## Evidence mapped

The supplied core and add-on audit catalogs include the following relevant
legacy surfaces:

- `online_admissions`, `online_admission_fields`,
  `online_admission_custom_field_value`, `online_admission_payment`;
- `fee_groups`, `fee_groups_feetype`, `fee_session_groups`, `feemasters`,
  `feetype`, `fees_discounts`, `fees_reminder`, `fee_receipt_no`;
- `student_fees`, `student_fees_master`, `student_fees_deposite`,
  `student_fees_discounts`, `student_applied_discounts`,
  `student_fees_processing`, `student_transport_fees`;
- `offline_fees_payments`, `payment_settings`, `gateway_ins`,
  `gateway_ins_response`, `cumulative_fine`;
- Quick Fees Create and Thermal Print add-on evidence;
- 28 payment-provider controller families including JazzCash, Stripe, PayPal
  and 2Checkout.

## Target mapping

| Legacy evidence | New target | Migration rule |
| --- | --- | --- |
| `online_admissions` | `admission_applications` | Preserve legacy ID in reversible link ledger; encrypt contact data; stage ambiguous duplicates |
| Online admission status/actions | `admission_application_events` | Reconstruct chronological states; never overwrite the current row without history |
| Fee group/master/type/session | `fee_plans` + `fee_plan_lines` | Create versioned class/session plans; convert amounts to integer minor units |
| Student fee assignment | `finance_documents` + lines | One posted document per accepted source identity and billing period |
| Student fee deposit | `finance_payments` + allocations | Separate receipt from its allocations; block duplicate receipt/provider identities |
| Discount/applied discount | `fee_concessions` + credit ledger entry | Preserve reason and approval where evidence exists; otherwise review |
| Transport fee | Plan/document line | Keep service code and refundable policy explicit |
| Offline payment | Payment with `offline_proof` channel | Require proof identity and maker-checker verification |
| Admission payment | Application-linked document/payment | Preserve applicant identity before student conversion |
| Fee-forward balance | Opening document/adjustment | Must reconcile to source control totals; never copy as an unaudited mutable balance |
| Receipt number | `finance_payments.receipt_number` | Unique within tenant; missing/duplicate values block import |
| Gateway response | `payment_gateway_events` | Hash raw evidence, verify provider signature and normalize once |
| Thermal/PDF receipt | Rendered payment evidence | Generate only after a posted payment; rendering is not financial authority |
| Fee assignment batch | `fee_assignments` | Preserve plan version, family/student identity and deterministic assignment key |
| Fee reminder | `fee_reminder_campaigns` + deliveries | Preserve template/policy evidence; never persist raw destination in the delivery ledger |
| Financial period totals | `finance_accounting_periods` | Recompute debit, credit and open-receivable controls; do not trust mutable source totals |
| Finance export | `finance_export_jobs` | Purpose-limit, checksum and expire every generated artifact |

## Required rehearsal inputs

Only an approved sanitized export may be used. Direct names, guardian contacts,
addresses, tokens, passwords, provider secrets and raw payment credentials are
forbidden. The rehearsal requires:

- pseudonymous application, household, student and family-account IDs;
- documents, deposits, allocations, discounts and transport lines;
- receipt/provider identities as non-secret hashes;
- integer minor-unit money and explicit currency;
- expected row counts and debit/credit control totals.

The deterministic reconciliation command is:

`node tools/data-reconciliation/reconcile_admissions_finance.mjs <input.json> <report.json>`

Any orphan family/document/payment reference, float money, duplicate payment
identity, over-allocation, invalid ledger direction or control-total mismatch
creates a blocking review item.
