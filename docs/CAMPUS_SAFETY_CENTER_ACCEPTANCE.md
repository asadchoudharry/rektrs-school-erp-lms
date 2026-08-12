# Campus Safety, Emergency Response & Reunification Center acceptance

## Accepted source boundary

The School ERP now has one tenant-safe campus emergency boundary instead of
treating a transport scan, clinic event or delivered alert as proof that every
person is safe.

- Versioned campus-safety policy with independent publication
- Campus and hazard-scoped risk plans with frozen roster, route and authority
  contact-tree checksums
- Evacuation, lockdown, shelter, medical and reunification drills
- Balanced zone observations and immutable drill completion receipts
- Idempotent incident opening and strictly monotonic command transitions
- Balanced expected, safe, assisted, missing and unknown accountability
- Snapshot-bound missing-person escalation and resolution
- Guardian-authority-bound reunification releases with duplicate prevention
- Separately approved public updates across governed communication channels
- Independent after-action closure
- Fourteen PostgreSQL forced-RLS tables
- Fifteen governed Laravel/OpenAPI/TypeScript/Flutter operations
- Interactive command, accountability, reunification, drill and assurance
  workspace

This boundary references SIS, attendance, visitors, transport, wellbeing,
communications and workflow evidence; it does not overwrite those domains'
source records or infer safety from their delivery events.

## Deterministic acceptance evidence

`tools/data-reconciliation/fixtures/campus-safety-center-sanitized-sample.json`
contains no direct person identifiers, locations precise enough to expose an
individual, or free-text incident narratives. Its **52 evidence rows** prove:

1. tenant isolation;
2. minimum disclosure;
3. monotonic policy versions;
4. independent policy approval;
5. active campus and hazard-scoped plan;
6. frozen roster checksum integrity;
7. route and contact-tree integrity;
8. balanced drill zones;
9. immutable drill completion;
10. idempotent incident identity;
11. monotonic command events;
12. exact accountability balance;
13. missing-person snapshot linkage;
14. missing-person resolution before incident close;
15. valid reunification session state;
16. guardian authority evidence;
17. one release per student and session;
18. separate public-update approval;
19. independent after-action closure;
20. linked audit receipts; and
21. exact control totals.

The checked-in rehearsal report passes **52 evidence rows and 21/21 controls
with zero blockers**, while deliberately retaining
`ready_for_production: false`.

## Security and operational decisions

- Direct names, phone numbers, addresses and incident narratives do not belong
  in command queues or reconciliation evidence.
- Notification delivery is communication evidence, never person-safety
  evidence.
- Missing-person escalation starts from a balanced roster snapshot.
- A guardian relationship alone does not authorize emergency release; current
  identity and purpose evidence are required.
- The public-message preparer cannot approve the same update.
- Incident closure fails while a missing-person case remains open.
- Drill results never overwrite real incident records.

## Runtime gates still required

Live emergency command remains fail-closed until all of the following pass:

- Laravel 13, PostgreSQL forced RLS, Valkey/queues and adversarial concurrency
  execution
- Approved campus plans, maps, rosters, roles and emergency policy
- Verified SIS, attendance, visitor, transport and clinic snapshot feeds
- Official SMS, WhatsApp, push, siren, PA and authority integrations
- Device replay, clock-skew, offline zone-lead and provider-failure drills
- Missing-person and guardian-reunification exercises with independent
  observers
- English, Urdu and Arabic/RTL accessibility and emergency-message acceptance
- Authenticated safety, school leadership, teacher, security, clinic and family
  UAT
- Approved production reconciliation with zero blockers

No source-only sample proves that a real emergency was managed or a real person
was safely released.
