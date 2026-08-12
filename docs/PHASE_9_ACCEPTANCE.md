# Phase 9 acceptance — Flutter mobile rebuild

Status: **In progress — connected source vertical complete; device proof pending**

Date: 12 August 2026

## Accepted in this checkpoint

- The supplied Smart School Flutter 5.0.0+1 archive remains quarantined
  migration evidence. Its 89 screens and 28 API service files are not copied as
  a trusted runtime.
- A clean Flutter 3 / Dart 3 application source exists for student, guardian
  and teacher daily experiences.
- Mobile navigation is derived from role capabilities rather than hidden menu
  items or client-owned permission decisions.
- Device installations use hashed device/public-key identities, attestation
  evidence, explicit trust state and revocation.
- Mobile sessions store token hashes only and are revoked with their
  installation.
- Pull checkpoints use monotonic server sequences, bounded collections and
  checksummed responses.
- Offline writes use an allowlisted, idempotent command outbox with aggregate
  hashes, payload checksums and expected versions.
- FCM/APNs registrations persist a token hash plus secret reference, consent
  basis, locale and quiet hours; raw push tokens are forbidden.
- Offline bundles are installation/role scoped, encrypted, checksummed, size
  bounded and expiring.
- Laravel source, OpenAPI, TypeScript and Dart clients expose the same mobile
  foundation routes.
- Seven read APIs now expose the signed-in role's overview, own installations,
  sync state, push consent, handoff/media/job state, accepted journeys and
  staff-only release readiness.
- Read documents exclude raw device/public-key evidence, session tokens, push
  tokens and secret references, sync aggregate/payload evidence, content and
  storage references, signing identities, release checksums and actor hashes.
- The web Mobile command center uses memory-only authentication and never
  substitutes rehearsal records after connection.
- Flutter accepts an injectable connected journey gateway and uses
  `flutter_secure_storage` for the access/refresh session envelope instead of
  shared preferences.
- The web Mobile command center exercises role switching, offline queue/sync,
  command conflicts, device revocation, push preferences and parity evidence.
- All 89 legacy screens reconcile into five accepted user-journey groups; the
  original screen files are never treated as trusted runtime code.
- Android Keystore/iOS Keychain, biometric unlock, Play Integrity and App
  Attest/DeviceCheck sit behind fail-closed provider interfaces.
- Payment, live-session and document deep links are allowlisted, expiring and
  checksum bound. A client return cannot settle a payment; only signed server
  evidence can consume the handoff.
- Mobile media is purpose/type/size/checksum bounded and remains in
  tenant-isolated quarantine until trusted malware-scan evidence releases it.
- Background sync, media-finalization and receipt jobs are allowlisted,
  idempotent, network constrained, retry bounded and expiring.
- English, Urdu and Arabic/RTL profiles support 100–200% dynamic type,
  reduced-motion and high-contrast policy.
- Mobile release records bind source, privacy manifest, SBOM, accessibility
  report and platform-signing evidence with separate preparation/approval.
- Sanitized mobile reconciliation is deterministic across 27 rows and 12
  controls; it blocks direct identifiers, raw credentials, duplicate
  identities, backwards cursors, unsafe commands, client-trusted payments,
  unscanned media, unsafe jobs, incomplete journey parity and false release
  approval.

## Security and product invariants

1. The mobile device never becomes the authority for tenant, institution,
   campus, role, child context, entitlement, money, grade or attendance state.
2. Cached permissions cannot override a server bootstrap.
3. There is no silent last-write-wins behavior for conflict-prone writes.
4. Raw access, refresh, push or payment credentials are not stored in audit or
   sync records.
5. A user may revoke only their own installation; revocation closes active
   sessions and push subscriptions together.
6. Sensitive offline collections require device unlock and expire according to
   role policy.
7. Legacy URLs, Firebase credentials and payment WebView callbacks are not
   copied into the new application.
8. A mobile client callback is never authoritative evidence of payment,
   attendance, grade, fee or release completion.
9. Unscanned media never leaves quarantine, and background work never accepts
   arbitrary task names or unbounded retries.
10. Source-ready release evidence is not store-ready evidence; platform
    signing, device acceptance and a separate approver remain mandatory.

## Runtime gates still required

- Install a supported Flutter SDK and execute analyze, unit, widget and golden
  tests.
- Implement the accepted Android Keystore, iOS Keychain, biometric unlock and
  encrypted local database adapters on real devices.
- Bind real Play Integrity and App Attest/DeviceCheck fixtures to the accepted
  provider seams.
- Bind FCM/APNs secret storage and delivery receipts.
- Execute the accepted SIS, attendance, finance, LMS, live-class,
  communication and operations APIs against Laravel/PostgreSQL.
- Run airplane-mode, packet-loss, clock-skew, background termination,
  duplicate-command and version-conflict device journeys.
- Run phone/tablet, small-screen, dynamic-type, TalkBack, VoiceOver, Urdu and
  Arabic/RTL acceptance.
- Bind payment-provider mobile handoff and deep-link fixtures without trusting
  a client callback as payment truth.
- Bind tenant-isolated object storage and malware scanning to the accepted media
  quarantine boundary.
- Execute background-job expiry, retry, termination and network-constraint
  fixtures.
- Produce Android/iOS signing, privacy manifests, SBOM and store-release
  evidence.
- Reconcile an approved sanitized production mobile export and resolve every
  blocking parity item.

Phase 9 must not be marked complete until these runtime gates have executable
evidence.
