# Retired standalone staging installer

**Retired — do not use this installer on the Dokploy-managed VPS.**

The former standalone Caddy + Docker Compose staging installer is no longer a
supported deployment path. Its installer/bootstrap scripts now fail closed.
It attempted to bind host ports 80/443, which are owned by Dokploy/Traefik.

The only supported staging deployment is Dokploy on the project-owned VPS.

Use [INSTALL-DOKPLOY.md](INSTALL-DOKPLOY.md) and select:

- Repository: asadchoudharry/rektrs-school-erp-lms
- Branch: staging
- Compose file: ./compose.dokploy.yaml
- Domain service: gateway:8080

compose.staging.yaml remains only as a profile-gated historical reference. Its
services do not start unless the explicit legacy-standalone profile is
selected. The old backup helper also requires explicit opt-in and must not be
used for Dokploy-managed volumes.

New tenants start empty. Smart School data is feature/schema reference only;
legacy students, households, guardians, enrollments and other records are never
imported. Use Dokploy Volume Backups and prove restore into an isolated
environment before acceptance.
