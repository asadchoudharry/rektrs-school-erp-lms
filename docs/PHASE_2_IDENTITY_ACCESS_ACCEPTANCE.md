# Phase 2 identity and privileged-access acceptance

Status: **In progress — identity/access source completion slice complete**

Date: 29 July 2026

## Accepted in this checkpoint

- Tenant invitations retain recipient email and invitation tokens only as
  SHA-256 evidence. A plaintext token is disclosed once and is never reissued
  on an idempotent replay.
- Acceptance binds the invitation to the authenticated matching email identity.
  Expired, revoked, cross-tenant and email-mismatched invitations fail closed.
- Privileged memberships enter `pending_mfa`; they cannot become active until
  the configured TOTP or WebAuthn broker verifies the challenge.
- MFA recovery codes are disclosed once, stored only as hashes and consumed
  through replay-protected recovery events.
- Tenant roles use optimistic versions, immutable assignment events and
  permission checksums. Wildcard custom roles and privileged self-escalation are
  rejected.
- Custom hostnames require an expiring DNS TXT token and retain only the token
  hash plus provider evidence checksum before certificate issuance.
- Standing impersonation is removed. A platform administrator can enter tenant
  context only with a tenant-approved, separately platform-approved,
  purpose-limited support token.
- Support approval expires after 15 minutes and an activated session expires
  after 30 minutes. Revocation clears the token hash immediately.
- Tenant access middleware requires either an active MFA-compliant membership
  or a valid support session whose scope permits the HTTP operation.
- Seven new tenant tables force PostgreSQL row-level security.
- Laravel routes, OpenAPI, TypeScript and Flutter/Dart clients expose the same
  identity and support operations.
- SaaS Admin exposes an interactive **Identity & access** workspace.

## Security invariants

1. Recipient email, invitation token, MFA secrets, recovery codes and support
   session tokens are never stored as plaintext.
2. Invitation, role assignment, recovery and support-session keys are
   idempotent within the active tenant.
3. Route binding remains under the active PostgreSQL tenant context.
4. A platform super administrator has no standing tenant bypass.
5. A platform actor cannot approve their own support request.
6. A tenant user cannot assign a privileged role to themselves.
7. MFA and DNS provider results require checksum evidence; browser/client
   callbacks are not authoritative.

## Runtime gates still required

- Execute migrations, Pest, PHPStan and Pint with PHP 8.3 and PostgreSQL.
- Run cross-tenant invitation, route-binding, role, domain and support-session
  attacks with forced RLS.
- Bind a production secret manager and TOTP/WebAuthn challenge broker.
- Bind DNS TXT verification and certificate providers with replay fixtures.
- Test clock skew, token expiry, concurrent acceptance/recovery and immediate
  support-session revocation.
- Import and reconcile approved sanitized users, memberships, roles and domains.
- Complete platform subscription/billing reconciliation.
