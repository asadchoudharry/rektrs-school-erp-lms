# Family Engagement Center migration map

## Legacy and target inputs

| Source | Target decision |
| --- | --- |
| Smart School student/guardian relationships | Import pseudonymous links only after duplicate and custody review |
| Front Office complaints and phone/call records | Separate service request, restricted complaint and communication evidence |
| Parent portal requests and acknowledgements | Convert only when requester authority and exact learner scope can be proven |
| Communication notices and delivery rows | Retain as delivery evidence; never infer consent or resolution |
| Timetable/calendar appointments | Rebuild as staff-slot evidence with timezone, collision and confirmation controls |
| Behaviour/health acknowledgements | Keep within the governed source domain and reference the family authority receipt |
| Fee, transport, attendance and document requests | Route to those ledgers; Family Engagement owns request lifecycle only |

## Migration sequence

1. Freeze approved guardian, student, household, contact, complaint and
   appointment snapshots.
2. Hash source identities inside the accepted tenant context.
3. Resolve duplicate guardians and ambiguous learner relationships through Data
   Quality Center.
4. Issue child-and-purpose authority records only from approved evidence.
5. Import requests and reconstruct a monotonic event sequence; unresolved
   history enters a steward queue.
6. Import appointments after timezone normalization and staff-slot collision
   checks.
7. Publish current consent notices before importing decisions; do not migrate a
   decision when the exact notice cannot be matched.
8. Import complaint summaries as checksums, independently assign investigators
   and preserve appeal clocks.
9. Generate resolution receipts only for terminal, reconciled sources.
10. Run the 20-control reconciliation and prove rollback before approval.

## Prohibited shortcuts

- Do not treat the presence of a guardian contact as decision authority.
- Do not copy direct names, phone numbers, email addresses, identity documents
  or complaint narratives into the fixture or audit receipt.
- Do not infer consent from notice delivery, portal login or silence.
- Do not let a complaint investigator decide the appeal.
- Do not close a request merely because a message was delivered.
- Do not set `ready_for_production: true` until approved production data,
  PostgreSQL RLS/concurrency, provider, policy and authenticated UAT evidence
  all pass.
