# Deploy School ERP + LMS through Dokploy

This repository is prepared for GitHub-to-Dokploy deployment on the project-owned
VPS at `https://staging.rektrs.com`. **Dokploy is the only supported staging
deployment target; Vercel is not an intended or supported target and no Vercel
deployment config/workflow is checked into this repository.** Dokploy/Traefik
terminates HTTPS and routes the domain to the internal `gateway` service on
port `8080`. Caddy then sends API, health, the native owner-onboarding route
(`/school-owner/onboarding`), and Laravel Vite assets (`/build/*`) to Laravel;
other paths go to the Vinext frontend.

## 1. DNS

Create this record before the first deployment:

| Type | Name | Value | TTL |
| --- | --- | --- | --- |
| A | `staging` | VPS public IPv4 | Auto |

Do not change the DNS or files for `synapse.rektrs.com`.

## 2. Dokploy source

Create a project named `Rektrs School Platform`, add a `Staging` environment,
then create a **Docker Compose** service with these values:

| Setting | Value |
| --- | --- |
| Service name | `school-erp-lms-staging` |
| Provider | GitHub |
| Repository | `asadchoudharry/rektrs-school-erp-lms` |
| Branch | `staging` |
| Compose path | `./compose.dokploy.yaml` |
| Compose type | Docker Compose, not Stack |
| Auto deploy | Enabled |
| Isolated deployment | Enabled |

Use Dokploy's Preview Compose action before the first deploy. The source file
does not bind host ports and does not set `container_name`.

## 3. Environment

Generate unique values on a trusted machine:

```bash
bash deploy/dokploy/generate-secrets.sh
```

Paste the generated lines into Dokploy's **Environment** tab. Do not commit the
generated output. `OPENAI_API_KEY` may remain blank until the approved provider
is enabled. Dokploy needs these variables:

```dotenv
STAGING_DOMAIN=staging.rektrs.com
APP_KEY=base64:GENERATE_A_RANDOM_32_BYTE_KEY
POSTGRES_ADMIN_PASSWORD=GENERATE_A_LONG_RANDOM_PASSWORD
SCHOOL_DB_PASSWORD=GENERATE_A_DIFFERENT_LONG_RANDOM_PASSWORD
OPENAI_API_KEY=
```

Changing either database password after PostgreSQL has initialized requires an
explicit database role/password rotation; editing only the Dokploy variable is
not sufficient.

## 4. Domain

In the Compose service's **Domains** tab add:

| Setting | Value |
| --- | --- |
| Host | `staging.rektrs.com` |
| Path | `/` |
| Service | `gateway` |
| Container port | `8080` |
| HTTPS | Enabled |
| Certificate | Let's Encrypt |
| Strip path | Disabled |

Dokploy injects the required Traefik labels and network configuration. Do not
add manual Traefik labels or publish host ports `80`/`443` in this Compose file.

## 5. First deployment

Click **Deploy**. The deployment builds the gateway, frontend, PostgreSQL and
Laravel images; initializes PostgreSQL/Valkey; runs migrations; and starts the
application, worker and scheduler. The optional system seeder creates only the
Starter plan when `SELF_SERVICE_ONBOARDING=true`; it does not seed school,
student, household, guardian or enrollment records. In Dokploy verify that
`postgres`, `valkey`, `app`, `frontend`, `gateway`, `worker` and
`scheduler` are healthy and that `migrate` completed successfully.

Open an `app` service terminal and bootstrap the first owner:

```bash
php artisan platform:bootstrap-owner
```

Save the MFA recovery codes in an approved password manager. They are not part
of this repository.

Run an external smoke check from a trusted terminal:

```bash
bash deploy/dokploy/healthcheck.sh
```

The frontend also publishes the non-secret release marker at
`https://staging.rektrs.com/.well-known/rektrs-release.json`. Its
`checkpoint` and `source_checkpoint` values must match
`docs/project-memory.json` for the candidate being tested. A healthy endpoint
with an older marker is not evidence that the new checkpoint deployed.

## 6. Automatic updates

Dokploy watches only the `staging` branch. The intended flow is:

```text
feature/* -> checks/review -> staging -> Dokploy auto-deploy -> UAT -> main
```

`main` is the stable source baseline and must not be selected for this staging
service. The `Staging live smoke` GitHub workflow follows every `staging`
push, waits for the live release marker to match the current checkpoint, then
records `/up` and frontend evidence. A failed deployment or failed marker
match must not be promoted; inspect the individual service logs and redeploy the
previous accepted commit after evaluating any database migration compatibility.

## 7. Persistent data and backups

The deployment uses stable named volumes:

- `rektrs-school-staging-postgres`
- `rektrs-school-staging-valkey`
- `rektrs-school-staging-storage`

Configure Dokploy Volume Backups for PostgreSQL and application storage before
accepting real tenant data. Prove a restore into an isolated environment before
UAT sign-off. New tenants start empty; legacy Smart School data imports are
disabled and are never part of onboarding. Never commit database dumps, uploaded
documents, provider credentials, Firebase files or real school data.

## Acceptance boundary

The repository contains the current checkpoint source and Dokploy deployment
contract. A successful container start begins runtime acceptance; it does not
make the platform production-ready. Fresh tenant and newly created school-data acceptance,
provider/device verification, security/performance/accessibility testing,
backup/restore proof and authenticated role UAT remain mandatory.

