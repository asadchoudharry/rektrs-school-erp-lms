# Source gaps and remaining evidence gates

## Cleared

- Complete Smart School 7.2 core application source: **supplied and audited**.
- Smart School install database schema: **supplied and audited**.
- Waveor authorized source archive: **supplied and audited**.
- Add-on and Flutter/mobile sources: **supplied and audited**.
- Private GitHub source and phase-by-phase PR workflow: **available and in use**.
- PHP 8.3+, Composer, PostgreSQL, Redis/Valkey and Docker delivery runtime: **available through the canonical CI/Dokploy path**.
- Canonical Laravel/PostgreSQL/Valkey repository runtime gate: **passing on accepted runtime-hardening slices**.
- Dokploy staging deployment identity and basic reachability: **checkpoint 67 passed the retained release-marker, Laravel /up and frontend live-smoke gate**.

## Still required for full parity and release acceptance

1. Sanitized production database dump or equivalent approved production-shaped Smart School/institution data, plus the uploaded-file manifest. The supplied install/seed schema is not production data.
2. A safe runnable legacy environment with representative users and verified workflows for calculation, permissions, reports, notifications and gateway behavior where parity cannot be established from source alone.
3. Representative production report/print outputs for content and layout reconciliation.
4. Any authoritative SRS/ERD/issue/test/deployment documents that exist outside the current repository and supplied source set.
5. Real provider/device fixtures and credentials required by payment, messaging, live-class/interoperability, object-storage/media, GPS/device, AI/retrieval and mobile-attestation boundaries.
6. Authenticated role UAT against approved data, including browser and Flutter device journeys.
7. Security, performance and accessibility acceptance evidence.
8. Verified backup/restore and disaster-recovery evidence.
9. Separately approved production cutover after all preceding gates pass.

## Effect

The source/schema, repository-runtime and basic staging-deployment blockers are no longer generic blockers. Remaining work is acceptance evidence that depends on approved data, representative legacy outputs/environments, real providers/devices and authorized users. Production remains **NO-GO** until those gates are evidenced; source tests or staging reachability do not substitute for them.
