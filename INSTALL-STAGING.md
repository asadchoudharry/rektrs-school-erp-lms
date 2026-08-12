# Install School ERP + LMS on staging.rektrs.com

This bundle installs the checkpoint 61 source on a Docker-capable Linux VPS.
It serves the review frontend and Laravel API through one HTTPS domain:

- `https://staging.rektrs.com/` — School ERP + LMS interface
- `https://staging.rektrs.com/api/v1/...` — Laravel API
- `https://staging.rektrs.com/up` — backend health endpoint

## Before installation

1. Point the DNS `A` record for `staging.rektrs.com` to the VPS public IPv4.
2. Allow inbound TCP ports `22`, `80`, and `443`; allow UDP `443` for HTTP/3.
3. Install Docker Engine and the Docker Compose plugin.
4. Use a clean staging VPS or an isolated staging directory. Do not overwrite
   the existing `synapse.rektrs.com` installation.

A practical starting VPS is 4 vCPU, 8 GB RAM and 60 GB SSD. More storage will
be needed before importing the legacy database and uploads.

## Install

```bash
unzip School-ERP-LMS-Staging-v61.zip
cd School-ERP-LMS-Staging-v61
ACME_EMAIL=your-admin-email@example.com bash deploy/staging/install.sh
```

The installer generates unique Laravel and PostgreSQL secrets in
`.env.staging`, builds the locked images, runs all migrations, starts the web
application, queue worker and scheduler, and requests an HTTPS certificate.

Create the first MFA-protected platform owner:

```bash
bash deploy/staging/bootstrap-owner.sh
```

Save the printed recovery codes securely; they are shown only once. Then open
`https://staging.rektrs.com`. Connected workspaces are prefilled with the same
API domain, but credentials and tokens remain memory-only in the browser.

## Verify

```bash
bash deploy/staging/healthcheck.sh
```

Create a database and file-storage backup:

```bash
bash deploy/staging/backup.sh
```

## Important boundary

This package starts a clean staging database. It does **not** include the live
Smart School database, uploaded student documents, provider keys, payment
credentials, GPS/biometric credentials, Firebase files or real school data.
Importing those items must be a separate approved migration rehearsal with
reconciliation and rollback evidence.

Checkpoint 61 has all nine source verticals connected, but zero verticals are
runtime-accepted. The staging installation begins that runtime acceptance; it
must not be promoted to production until migration, provider/device, security,
performance, backup/restore and authenticated UAT gates pass.

