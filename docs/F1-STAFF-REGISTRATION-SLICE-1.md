# F1 slice 1 — candidate, unverified

Backend-only invitation-bound new identity registration. Existing identities are not
modified by the new route. Existing authenticated acceptance refuses membership overwrite.
Independent encrypted email proof is sent only through configured SMTP, never returned
to the caller. No provider purchase or live email test authorized. Role and inviter
authority are revalidated during registration. Existing invitation issuance is unchanged.
No new tenant table or legacy data. Existing MFA and fee maker-checker remain unchanged.

Endpoints: POST /api/v1/auth/staff-invitations/proof and /register.
Both use the existing auth-token limiter. Proof expires after 15 minutes and is
bound to tenant, invitation and recipient. Successful registration consumes invitation.

F1-UX01: vendor registration markup not inspected; no UI claimed.
Supervisor must run Pint, Larastan and Pest and inspect the actual diff.
OpenAPI/generated client synchronization, existing-user acceptance without an existing
tenant token, delivery integration, concurrency and full F1-T01–T26 coverage,
and fee-plan real-role approval remain pending. Do not treat as full F1 acceptance.
