# A1 slice 2 — external evidence adapters

This slice consumes supervisor-approved real journey evidence; it does not create users,
send messages, import legacy data or replace actual browser execution. The original 17
pilot execution record remains supervisor-held. The 26 proposed IDs map to G02 or G03
and G07, with actor descriptions (not assumed repository role keys).

## Execution
Use clean checkout, dedicated local Docker host, synthetic pilot only. Configure
A1_TENANT_ID (UUID), A1_PGSERVICE (libpq service for school_app; read-only SQL),
A1_EVIDENCE_DIR (restricted directory outside checkout), A1_TRUSTED_PUBLIC_KEY
(Ed25519 supervisor public key from independent trusted channel). Do not put secrets
in source or evidence. For recovery explicitly set A1_ALLOW_SYNTHETIC_RESTORE=yes,
with the pinned PostgreSQL image already available locally.

Each required external gate has Gxx.json and Gxx.sig (raw detached Ed25519 signature
over exact JSON bytes). Manifest: schema_version:2, commit_sha, gate_id, tenant_id,
checks:[{id,status:"PASS",artifacts:[{path,sha256}]}], journeys:[{id,actor,
actor_hashes:[64 lowercase hex],status:"PASS",artifacts:[{path,sha256}]}].
Exact check/actor/journey IDs are in the pilot fixture. Artifacts must be nonempty
evidence in substance; signer is responsible for actual execution and review. Hashes
authenticate bytes, not their factual content. The verifier does not independently
establish owner identity, authenticate external provider APIs or interpret browser
screenshots. Never sign synthetic rehearsal as real UAT.

G02: empty_before counts for students, households, guardians, enrollments, legacy_links;
expected_metrics exactly matches independent SQL JSON (counts, ledger totals by currency,
invoice and allocation arithmetic errors). Full academic/operations reconciliation is
required in signed artifacts, not independently recomputed by this SQL slice.
G03: deliveries [{id,journey_id,provider_message_id_hash}] for J23/J24; signed provider
receipts plus actual ERP delivered status/hash. Provider failure/replay and documents
require external artifacts. No SMS is sent by this adapter.
G05: other_tenant_id, student_a, student_b; live RLS catalog and two-way scoped read
probes, plus external write-denial, worker, scans, load and accessibility evidence.
G06: backup:{path,sha256} (custom-format synthetic database dump), expected_metrics,
max_restore_ms. Restores into a networkless throwaway local container, checks SQL
and RLS, removes only the created container. No backup capture from live staging.
Restored application role smoke and RPO evidence must be supplied externally and
bound to the backup; this adapter does not start Laravel in the restored environment.
G07: owner_approval:true plus signed evidence of real role/browser and owner approval.
The supervisor signing key is the trust anchor, not an owner's direct signature.

Run: bash scripts/acceptance/run.sh --profile pilot
Verify: bash scripts/acceptance/verify-evidence.sh /private/path/report.json FULL_SHA
Reconcile: bash scripts/acceptance/reconcile.sh
Restore: bash scripts/acceptance/restore-drill.sh

Node test: node --test scripts/acceptance/evidence.test.mjs
Pest test: AcceptancePilotProfileTest.php (existing Unit suite).
No runtime or local gate rerun performed in this lane by supervisor instruction.
Aggregate verification requires all six applicable gates and all 26 mapped journeys.
It validates signed inputs and local output checksums, not a malicious local runner;
supervisor must retain independent execution evidence. Production remains NO_GO.
