# Campus Safety Center migration map

## Legacy and target inputs

| Source | Target decision |
| --- | --- |
| Student, staff and class registers | Freeze pseudonymous expected-person rosters by campus zone |
| Attendance and timetable | Use only as time-bound roster evidence; never infer present safety |
| Visitor and gate records | Include current on-campus visitors through hashed references |
| Transport boarding and route data | Reconcile riders in transit separately from campus zones |
| Clinic and safeguarding records | Share only minimum emergency-care or safeguarding authority evidence |
| SMS, WhatsApp, push and notices | Retain delivery receipts separately; never convert delivery to safety |
| Existing drill sheets and incident logs | Rebuild ordered evidence or quarantine gaps for steward review |
| Parent/guardian contacts | Resolve through verified Family Engagement authority before reunification |

## Migration sequence

1. Freeze approved campuses, buildings, zones, routes, assembly points and
   authority roles.
2. Hash student, staff, visitor and transport identities inside the accepted
   tenant context.
3. Resolve duplicate or ambiguous person/zone links through Data Quality Center.
4. Publish the campus-safety policy with separate approval.
5. Import risk plans only when roster, route-map and contact-tree evidence is in
   review.
6. Import drills as drill-only evidence and balance every zone.
7. Rebuild real incidents with monotonic command events; quarantine event gaps.
8. Link missing-person cases only to qualifying accountability snapshots.
9. Link reunification receipts to active verified guardian authority.
10. Preserve communication delivery as a reference, not as person-safety proof.
11. Close after-action reviews through a different authorized actor.
12. Run the 21-control reconciliation and prove rollback before approval.

## Prohibited shortcuts

- Do not infer person safety from notification delivery, attendance, a bus scan
  or a portal login.
- Do not copy names, phone numbers, addresses, narrative incident notes or raw
  identity documents into fixtures or audit receipts.
- Do not resolve an incident while a missing-person case remains open.
- Do not allow duplicate student release in one reunification session.
- Do not let the public-message preparer approve the same update.
- Do not set `ready_for_production: true` until approved production data,
  PostgreSQL RLS/concurrency, providers, emergency-policy review, drills and
  authenticated UAT all pass.
