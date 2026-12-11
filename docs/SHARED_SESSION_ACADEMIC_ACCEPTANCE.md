# Shared-Session Academic Workspace Acceptance Boundary

This slice replaces the generic connected `/academics`, `/attendance`, `/timetable` and `/examinations` route bodies with a dedicated live academic operations workspace that reuses the canonical in-memory School session.

Accepted in source:
- academic structure is read through the existing SIS structure contract under the current tenant/institution/campus/session context;
- attendance reads and register submission use the existing academic operations client and its server-returned capabilities;
- attendance corrections remain separate maker/checker commands;
- timetable entries, conflict evidence, subject offerings and substitution workflows use the existing academic operations contract;
- examination marks, result lock, approval and publication use the existing server state-machine endpoints;
- route visibility remains token-ability driven and the dedicated workspace never issues a second authentication token;
- no sample/rehearsal academic records are used on the canonical routes;
- responsive and reduced-motion behavior is covered by the source contract tests.

Explicit boundary:
- this frontend slice does not add a new subject-offering teacher reassignment API because the generated contract does not currently expose one; current offering teacher links are read-only, while timetable entries can carry a teacher membership assignment where authorized;
- backend authorization, PostgreSQL RLS, concurrency/state validation, maker-checker separation, audit evidence and idempotency remain server-authoritative;
- this slice does not by itself prove provider/device integration, migrated-data reconciliation, mobile parity, browser UAT, performance, security or production cutover readiness.
