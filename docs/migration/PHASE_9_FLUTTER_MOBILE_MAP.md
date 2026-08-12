# Phase 9 — Flutter mobile migration map

The legacy Smart School Flutter archive is an evidence source. Migration is by
accepted user journey and server contract, not file-for-file screen copying.

| Legacy evidence | New boundary | Migration decision |
| --- | --- | --- |
| URL page and school verification | Hosted tenant discovery and authenticated bootstrap | Remove user-entered executable base URLs; verify institution identity before sign-in |
| Shared-preference auth/session helpers | Secure session vault and revocable installation | Keep short-lived credentials in platform secure storage; persist hashes server-side |
| Dashboard/profile/child switch | Role and child-context bootstrap | Server returns current least-privilege capability manifest |
| Attendance/timetable/homework/results | Versioned domain APIs plus encrypted read cache | Cache bounded projections; server remains authority |
| Teacher attendance and grading | Idempotent offline command outbox | Require aggregate hash, payload checksum, expected version and visible conflicts |
| Fees/payment WebViews | Payment-intent handoff and server webhook truth | Never accept a client success callback as settled payment |
| Notifications/Firebase config | Consent-aware FCM/APNs subscription | Store token hash and secret reference; no credential-bearing config in source |
| Downloads/documents/course media | Tenant-isolated, expiring offline bundle | Checksum, encryption key reference, role/install scope and expiry are mandatory |
| Zoom/Meet/course/quiz screens | Accepted LMS/live-class API clients | Provider links and attendance evidence remain server issued |
| 89 screen files | Five journey groups in parity register | Merge duplicated screens into role-aware flows; preserve business capability |

## New source records

- `mobile_device_installations`
- `mobile_sessions`
- `mobile_sync_checkpoints`
- `mobile_sync_commands`
- `mobile_push_subscriptions`
- `mobile_offline_bundles`
- `mobile_deep_link_handoffs`
- `mobile_media_uploads`
- `mobile_background_jobs`
- `mobile_journey_acceptances`
- `mobile_release_artifacts`

Every table carries `tenant_id`, forces PostgreSQL RLS when available and uses
replay-safe identities. Direct user identifiers and raw mobile credentials are
forbidden in sanitized migration evidence.

## Reconciliation

`tools/data-reconciliation/reconcile_mobile_foundation.mjs` verifies:

1. replay-safe installation, session, checkpoint, command, push and bundle
   identities;
2. hashed device identity and attestation trust;
3. hashed, expiring and revocable sessions;
4. monotonic checksummed pull checkpoints;
5. allowlisted idempotent offline commands;
6. secret-referenced consent-aware push; and
7. encrypted bounded and expiring offline bundles;
8. expiring deep links whose consumed state comes only from signed server
   evidence;
9. checksum-bound media quarantine and trusted scan release;
10. allowlisted, bounded and idempotent background execution;
11. complete 89-screen journey, locale and accessibility parity; and
12. privacy, SBOM, accessibility, signing and maker-checker release evidence.

The supplied 27-row sample contains no direct identifiers or raw tokens and is
only a deterministic rehearsal fixture. It does not prove real store signing,
device accessibility, provider delivery or production-data parity.
