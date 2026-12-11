# A1 slice 7 — G03 communication receipt reconciliation

G03 now delegates campaign and fee-reminder receipt reconciliation to a pure verifier. It requires J23 and J24, unique UUID delivery identities, SHA-256 provider message ID hashes, complete ERP row coverage, channel=sms, status=delivered, and exact provider/ERP hash equality. A provider-accepted response is not treated as delivered.

The adapter still validates UUIDs before constructing the fixed-column SQL lookup; no arbitrary SQL or user-controlled table/column names are introduced. Signed evidence and independent ERP rows must both agree.

Node: `node --test scripts/acceptance/communications.test.mjs`.

No real Sendqon delivery or authenticated staging run is claimed. Those require tenant-owned provider credentials, actual campaign/reminder execution, provider receipts and independent ERP reconciliation. G03 remains externally gated until those artifacts exist.
