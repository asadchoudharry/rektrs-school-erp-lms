# Phase 7 operational modules migration map

## Scope

This slice adapts Smart School 7.2 staff/payroll, library, transport, hostel,
inventory and front-office evidence into tenant-scoped operational aggregates.
Legacy identifiers are preserved through the existing reversible legacy-record
ledger; direct production identifiers are forbidden from rehearsal fixtures.

| Legacy area | New aggregate | Migration rule |
| --- | --- | --- |
| `staff`, roles, designations and timeline | employee + employment lifecycle events | One employee identity per tenant/employee number; status changes append events |
| staff applications, leaves and allowances | recruitment + leave + benefit enrollment | Hash candidate/provider identities; preserve balance snapshots, date evidence and decision actors |
| payroll, allowances, deductions and payslips | payroll period/run/entry + bank export job | Convert money to integer minor units; require gross − deductions = net, maker-checker approval and expiring checksummed exports |
| books, copies, members and issues | library item + loan + reservation + fine entry | Migrate accession copies separately; preserve queue position and append fine charge/waiver/payment entries |
| routes, vehicles, pickup points and student transport | route + assignment + boarding/location event + maintenance | Preserve assignment history; deduplicate device/provider event keys; bound GPS precision and retention |
| hostel, rooms and student-session residence | room + allocation + leave + welfare + meal event | Reject bed/resident overlaps; preserve guardian evidence, safeguarding basis and meal identities |
| items, stock, issue and receipts | inventory item + movement + requisition + fixed asset/custody | Rebuild balances from ordered integer movements; verify line totals and preserve asset custody history |
| visitors, purpose, postal dispatch and complaints | front-office visit + service-desk ticket | Hash requester/contact identifiers; retain purpose, host, allowed area, SLA and expiry |

## Required acceptance

- All Phase 7 tables enforce tenant RLS in PostgreSQL.
- Money and quantity fields use integers and deterministic control totals.
- Event, allocation, loan, movement and visit keys are replay safe.
- Payroll approval uses a different actor from preparation.
- Payroll bank artifacts require an approved run, explicit purpose, checksum and
  short expiry.
- Custody transitions use row locks and never silently overwrite history.
- Location evidence uses a replay-safe provider key, device hash, bounded
  geohash precision and deletion deadline.
- Recruitment, welfare and service-desk fixtures contain hashes/checksums only,
  never direct candidate, resident or requester text.
- Sanitized reconciliation reports contain no direct identifiers.
- Every orphan, duplicate, overlap or invalid balance is resolved before import.
