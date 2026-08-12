# Authentication and first-operator bootstrap acceptance

Last updated: 1 August 2026.

Status: **Source boundary implemented; integrated Laravel/PostgreSQL/Valkey
execution pending.**

## Implemented boundary

- `User` now uses Sanctum API tokens with explicit expiry and a production
  token prefix.
- The public token endpoint uses a composite email/IP and IP-only rate limit,
  generic denial responses and a persistent account lock after repeated
  failures.
- Platform tokens require a verified email, active operator, TOTP or one-time
  recovery code and the `platform:operator` ability.
- Tenant tokens are derived from one current active membership, carry an exact
  `tenant:<uuid>` ability and cannot select another tenant by changing a
  request header.
- A pending-MFA membership receives only a ten-minute
  `identity:mfa:enroll` token; it does not receive ordinary tenant authority.
- TOTP steps cannot be replayed. Recovery codes are stored only as hashes and
  are removed atomically when consumed.
- Current-token and all-token revocation endpoints are authenticated and
  audited.
- The first platform owner is created exactly once under a PostgreSQL advisory
  lock. There is no default password and no command-line password or TOTP
  secret option; secrets are entered interactively or read from JSON on
  standard input.
- Filament platform sessions require a fresh second-factor session challenge
  after password authentication.
- Authentication evidence stores only hashed email, IP, user-agent and device
  context. PostgreSQL rejects updates or deletes on the evidence table.
- OpenAPI and the generated TypeScript client expose token issuance, identity
  inspection and both revocation operations.

## Executed evidence

| Gate | Result |
| --- | --- |
| Authentication source/adversarial controls | Passed, 5/5 |
| Changed PHP syntax on PHP 8.3 | Passed, 31/31 files |
| Repository source regression before compiled artifact | Passed, 362/362 |
| Root lint | Passed |
| TOTP and credential-policy PHP unit tests | Added; execution pending platform PHP dependencies |
| Bootstrap, login, revocation and foreign-tenant PostgreSQL features | Added; execution pending Docker-capable runner |

## Promotion boundary

This source checkpoint does not promote production readiness. The committed
authentication tests must execute through `scripts/runtime-acceptance.sh`
against the non-superuser PostgreSQL role and real Valkey-backed rate limiting.
The first-owner command must also be rehearsed in a disposable environment,
including backup of recovery codes, token expiry, lockout recovery, session MFA,
all-token revocation and append-only audit attacks. Production identity data and
the real operator account are not used in source tests.
