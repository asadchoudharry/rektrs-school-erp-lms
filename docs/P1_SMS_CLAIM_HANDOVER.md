# P1 Slice 1 — claim-only handover

Base: dd9e37b78ea6bfed1a5bfeebaee7c34d35464978. No network sends, no provider spend, no migration of legacy data. SMS worker stops at a persisted claim. Send/Record and recovery of claimed or provider-unavailable rows are subsequent work. Other channel behavior is not enabled by this slice.

Existing governed secret references are metadata only: no token store/resolver was found; no token is written to secret_reference. Existing health evidence is not actual provider validation. A04 and A05 cover claim eligibility and metadata minimization only, not invalid-token activation or encrypted credential storage. A11/A13 cover sequential replay and no HTTP effects; concurrent PostgreSQL and transaction-fault injection proof remain pending. Console selection and live provider probe are not delivered here. SMS production profile is fixed to sendqon, communications, sms.send, and the documented origin; the capability string is an internal proposed identifier. No API endpoint shape is assumed.

Supervisor runs Pint, Larastan and Pest on the branch; no local or CI runs by this lane. Real controlled campaign and fee reminder plus receipt reconciliation remain required. No production acceptance claim.
