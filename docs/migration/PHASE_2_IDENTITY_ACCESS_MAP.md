# Phase 2 identity and privileged-access migration map

The Smart School and Waveor identity sources remain evidence inputs. Passwords,
tokens, recovery codes, provider credentials and historical impersonation
sessions must never be copied.

| Source evidence | Governed target | Migration rule |
| --- | --- | --- |
| Smart School users and role assignments | `users`, `tenant_memberships`, `tenant_roles` | Normalize per tenant; map only approved active identities and scoped permissions |
| Waveor invitations | `tenant_invitations` | Reissue new expiring invitations; preserve no plaintext legacy token |
| Two-factor configuration evidence | `mfa_enrollments` | Require fresh enrollment; migrate no secret or recovery code |
| Smart School/Waveor domains | `tenant_domains` | Normalize hostname and require fresh DNS ownership proof |
| Waveor impersonation capability | `tenant_support_sessions` | Do not migrate; replace with new tenant-approved, 30-minute sessions |
| Role change logs | `tenant_role_assignment_events` | Append checksummed assignment evidence with legacy references stored only in the migration ledger |

## Blocking review classes

- duplicate normalized email inside a tenant;
- one user mapped to conflicting active memberships;
- wildcard or unknown permissions;
- privileged membership without fresh MFA;
- duplicate hostname claims;
- legacy impersonation or unbounded support tokens; and
- direct secret, recovery-code or provider-credential values.

This map is ready for an approved sanitized rehearsal. It is **not production identity migration evidence** until PostgreSQL/RLS execution and control totals pass.
