# P1 — Sendqon delivery receipts (receipt reconciliation)

Supervisor-authored slice (cycle 142b). Status: write API + reconciliation only.
Read API, connected UI, browser acceptance and fresh-tenant acceptance are still
open under the repo's six-layer completion rule — this slice is NOT the whole
P1 item.

## What it is

Sendqon delivery callbacks reconcile a sent SMS against the delivery record
that `SendClaimedSms` created. One callback = one durable receipt row
(`communication_delivery_receipts`) plus, when the delivery is still in flight,
a state transition on `communication_deliveries` (and its latest
`communication_delivery_attempts` row) and an `AuditEvent`.

## Endpoint

`POST /api/v1/communications/providers/sendqon/{profile}/delivery-callbacks`

Authenticated service-actor relay — the same admission pattern as the P2
merchant gateway callback (`MerchantGatewayCallbackController`):

- Bearer token issued for the Sendqon credential profile
  (`PaymentGatewayProfile`, provider `sendqon`, sandbox, active, verified).
- Actor must be active, not a platform identity, and hold the profile as its
  `system_actor_id`.
- `TenantMembership` role `communications_delivery_worker` with exactly the
  permission `communications.delivery_events.ingest`.
- Token name `sendqon-delivery-<profile-id>` with abilities
  `tenant:<tenant-id>` and `communications.delivery_events.ingest`.
- Throttle `60,1`.

Body:

```json
{
  "configuration_version": 1,
  "payload": {
    "id": "evt_…",
    "message_id": "msg_…",
    "status": "delivered",
    "failure_code": "sendqon_no_route",
    "occurred_at": "2026-12-07T10:00:00+00:00"
  },
  "signature": "<hmac-sha256 hex>"
}
```

- `payload.status` is one of `delivered` / `failed` / `pending`.
- `payload.id` is the provider event identity (≤ 160 chars) — the idempotency key.
- `payload.message_id` is the Sendqon provider message id. The platform only
  ever stores `sha256(message_id)` on the delivery/attempt rows, so the
  callback is matched by hashing the presented id — the raw id is never stored.
- `failure_code` is optional, bounded to 80 chars; `occurred_at` is optional.
- `signature` is `HMAC-SHA256(json_encode(payload), tenant Sendqon secret)`,
  where the secret is the tenant's stored Sendqon credential
  (`PaymentGatewayProfile.encrypted_credentials['secret']`, P2 encrypted
  credential store). The secret is never logged, returned or stored in the
  receipt — only `sha256(signature)` is kept.

## Reconciliation rules (`ReconcileSendqonDeliveryReceipt`)

- The delivery is found by `(tenant, channel=sms, provider_message_id_hash)`.
  A receipt for a message this tenant never sent is rejected 422 **before**
  any durable record is created (fail closed, no oracle).
- The receipt row is unique on `(tenant_id, provider, provider_event_id)`.
  A replay with the same event id and the same canonical payload hash returns
  `meta.replayed = true` and the original receipt id; a replay with a changed
  payload is rejected 422. A per-event advisory lock
  (`communication-receipt:sendqon:<event-id>`) serializes concurrent replays.
- Delivery transitions apply only from in-flight states
  (`sending`, `provider_accepted`, `unknown`):
  - `delivered` → delivery `delivered`, `delivered_at` set, `failure_code` cleared.
  - `failed` → delivery `failed`, `failure_code` stored (default
    `sendqon_delivery_failed`).
  - `pending` → receipt recorded, delivery untouched.
- A receipt for an already terminal delivery (`delivered` / `failed`) is
  recorded but never regresses it (`meta.applied = false`).
- The latest matching attempt row moves with the delivery on terminal
  transitions. Every newly created receipt writes an `AuditEvent`
  (`communications.delivery_receipt.<status>`).

## Response

```json
{ "data": { "id": "<receipt-id>" }, "meta": { "replayed": false, "applied": true } }
```

## Known limits

- The signature scheme is the platform's documented callback contract. It is
  NOT verified against a published Sendqon callback spec — no such spec exists
  in this repo. If Sendqon's real callback format differs (field names,
  signature header, event identity), the verifier/normalizer is the one place
  to adapt; the reconciliation rules do not change.
- There is no public unauthenticated webhook ingress by design: an
  unauthenticated endpoint could not verify the caller without a stored shared
  secret, and the P2 service-actor relay is the established admission pattern.
  The external Sendqon → relay hop is an operator concern, not part of this slice.
- No read API or UI for receipts yet; receipts are observable via the
  `communication_delivery_receipts` table and the audit trail.
