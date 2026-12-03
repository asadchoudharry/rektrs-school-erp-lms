# A1 slice 1 — Pilot orchestration foundation

Base: dd9e37b. No production behavior, database schema, deployment or CI changes.

Run from a clean checkout on an isolated local development host:
- `bash scripts/acceptance/preflight.sh` — report scope and NOT_RUN states without executing gates.
- `bash scripts/acceptance/run.sh --profile pilot --gate G01` — invoke the existing canonical Docker runtime and evidence verifier.
- `bash scripts/acceptance/run.sh --profile pilot` — execute implemented adapters; remaining required gates explicitly BLOCKED.
- G04 is NOT_APPLICABLE only for this web-first profile.

Reports are written to a unique private temporary directory outside the checkout. Treat canonical runtime logs as restricted evidence. The numeric local run identifier isolates Compose projects and satisfies the existing verifier format; it is not a GitHub workflow run. Never promote it as CI evidence. Run only on a dedicated local Docker host with port 8000 available. The canonical script cleans its own volumes.

G02/G03/G05/G06/G07 adapters, aggregate evidence verification, original supervisor journey mapping and browser/provider/restore proof remain later slices. The 26 catalogue entries are proposed design IDs, not the original 17 supervisor journeys. No journey is claimed executed. No owner sign-off inferred. Exit 0 from preflight or a selected gate is not pilot acceptance; 1 means gate failure, 2 blocked, 3 invalid checkout/arguments. Full production remains NO_GO.

The canonical gate and Pest test are pending independent local execution; no test results are asserted in this document.
