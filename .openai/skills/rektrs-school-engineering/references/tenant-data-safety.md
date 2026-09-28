# Tenant, data and transaction safety

## Tenant isolation

- `TenantContext` carries tenant plus optional institution/campus/academic-session scope.
- Tenant-owned PostgreSQL tables must use the canonical forced-RLS contract expected by `scripts/verify-runtime-evidence.sh`.
- Runtime verification requires the application DB role to be `school_app` with neither superuser nor `BYPASSRLS` privilege.
- Any worker/queue path must initialize and clear tenant context explicitly; never rely on process-local residue.
- Cache/storage/search/realtime/provider identities must be tenant namespaced when they can cross requests/processes.

## Authorization

- Enforce authorization at trusted Laravel/data boundaries.
- Membership abilities and platform roles are not interchangeable; preserve the existing role/ability model owned by current source.
- Sensitive reads require minimum disclosure, not merely route protection.
- Portal/guardian/student paths must remain linked-identity scoped; restricted safeguarding/health/admin information remains role-limited.

## Exact replay and concurrency

For commands where duplicate execution can cause durable effects:

1. Normalize server-authoritative input first.
2. Build a deterministic/canonical request fingerprint where the domain uses one.
3. Serialize identity creation before checking/creating the durable record when the identity row may not exist yet.
4. Lock the authoritative row/graph before transition or publication when state can drift concurrently.
5. Allow retry only when persisted actor + business evidence + replay identity/fingerprint match the original effect.
6. Reject changed, unverifiable or foreign-scope retries.
7. Ensure replay does not duplicate audit, ledger, number allocation, custody, certificate, publication or provider effects.

Legacy compatibility must be narrow and evidence-bound; do not turn absence of a new checksum into a permissive replay path.

## Maker-checker

Where a workflow is governed by independent approval, the maker cannot approve/publish their own staged/requested effect. Preserve independent actor evidence in the durable record/audit trail.

## Finance

The accepted finance architecture is ledger-first:

- family balances derive from append-only debit/credit ledger evidence;
- money uses integer minor units plus explicit ISO currency;
- posted payments/ledger entries are not edited or deleted;
- corrections use reversal or adjustment evidence;
- allocations cannot exceed payment or document open balance;
- gateway/provider identities are replay protected;
- receipt rendering is evidence derived from posted payment, not transaction authority.

Read `docs/adr/ADR-0005-ledger-first-school-finance.md` before finance persistence changes.

## Migrations

For persistent-state changes:

- preserve tenant/RLS invariants;
- make migrations restartable where practical;
- use expand-migrate-contract for risky compatibility changes;
- separate destructive cleanup from initial rollout;
- consider long locks, indexes and rolling-version compatibility;
- update expected tenant-table/runtime manifests when the schema contract changes;
- require backup/restore strategy before destructive production migration.
