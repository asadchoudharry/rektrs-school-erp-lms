# Waveor SaaS control-plane adaptation

## Source evidence

The authorized `wave-main(1).zip` archive is now available and hashed.

- Wave version: **3.0.6**
- License: **MIT**
- Framework: **Laravel ^12.18**
- Internal admin: **Filament ^4.0**
- Application PHP files: **59**
- Migrations: **31**
- Filament resources: **10**
- Tests: **27**

The former repository-access blocker is closed.

## Architecture decision

Waveor is a useful SaaS behavior reference, but it is not the School platform
base. Directly merging it would downgrade the approved Laravel 13/Filament 5
stack and introduce a second Livewire/theme application beside the required
Inertia/React product.

The clean adaptation therefore:

1. Preserves Waveor's MIT notice and source provenance.
2. Ports verified SaaS rules through project-owned Laravel 13 application
   services and contracts.
3. Uses Filament 5 only for trusted platform-owner operations.
4. Keeps Student, Parent, Teacher and Institution Admin experiences in the
   shared React design system.
5. Replaces unrestricted impersonation with tenant-approved, time-limited,
   purpose-bound support sessions.
6. Normalizes plan features/limits into explicit entitlements.
7. Keeps billing provider adapters behind idempotent, signed webhook contracts.

## Completed mappings

Thirteen decisions covering authentication, roles, plans, subscriptions,
Stripe, Paddle, impersonation, API keys, notifications, activity logs, privacy,
CMS and themes/plugins are in `docs/audit/waveor-capability-map.csv`.

The first source-applied controls are:

- plan feature and limit contracts;
- tenant subscriptions and trials;
- tenant feature entitlements;
- idempotent provisioning;
- privacy-safe audit metadata;
- immutable administrative audit events.

## Remaining exit gates

- Composer resolves Laravel 13 and Filament 5 in the delivery runtime.
- PostgreSQL migrations and RLS policies execute.
- Provisioning, subscription, webhook, support-session and isolation tests pass.
- Filament resources use the same application actions and policies as the API.
- No Wave theme, legacy JWT choice or unrestricted impersonation path enters
  the product.
