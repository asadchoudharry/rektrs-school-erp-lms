# Staging source-bound release marker

A green release-marker comparison must identify the deployed source, not just the
last recorded project checkpoint. The former marker used only the checkpoint
number and could match unchanged metadata even when the application image was
from another commit. Checkpoint 74's live smoke matched checkpoint 72 and then
returned HTTP 403 for both Laravel `/up` and the frontend.

`scripts/write-release-marker.mjs` now emits a version-2 marker with
`source_digest`: a deterministic SHA-256 over the application roots and root
build inputs listed by `scripts/release-source-digest.mjs`. This is a scoped
source fingerprint, **not** a Git commit SHA or a cryptographic build attestation.
CI and the production frontend Docker build compute it independently. The
generated `public/.well-known/rektrs-release.json` is excluded from its own
digest to avoid recursion; generated assets, local dependencies, secrets and
Git metadata are excluded too.

To verify a release, compare the live marker against the marker produced by the
same branch checkout. A mismatch means the expected source was not observed,
regardless of whether checkpoint numbers agree. A matching source digest only
proves the marker source identity: it does not replace `/up`, homepage, Inertia
asset, PostgreSQL, Valkey or authenticated workflow checks. HTTP 403 on `/up`
and `/` remains a separately failed availability/security-routing gate.
Inspect response headers, Laravel/Caddy/Dokploy proxy routing and any upstream
access policy before declaring staging healthy.

Do not reset live databases/volumes, import Smart School data, loosen platform
authorization or bypass maker-checker to resolve a deployment smoke failure.

## Safe HTTP 403 diagnostics

The Dokploy healthcheck probes both Laravel `/up` and the frontend `/` even if the first one fails. On non-2xx responses it emits HTTP status and an allowlist of edge/origin headers (for example Server, Via, CF-Ray and Content-Type), never Set-Cookie, Authorization or response body. Use this evidence with gateway/Dokploy logs to locate the 403-producing layer. The change does not bypass access controls, alter host routing or claim that the origin is repaired.
