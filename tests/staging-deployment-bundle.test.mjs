import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";

const read = (path) => readFileSync(new URL(`../${path}`, import.meta.url), "utf8");

test("staging bundle exposes one HTTPS origin and all required services", () => {
  const compose = read("compose.staging.yaml");
  for (const service of ["gateway", "frontend", "postgres", "valkey", "migrate", "app", "worker", "scheduler"]) {
    assert.match(compose, new RegExp(`\\n  ${service}:`));
  }
  assert.match(compose, /APP_URL: https:\/\/\$\{STAGING_DOMAIN/);
  assert.match(compose, /NEXT_PUBLIC_RUNTIME_API_URL: https:\/\/\$\{STAGING_DOMAIN/);
  assert.match(compose, /APP_KEY: \$\{APP_KEY:\?/);
  assert.match(compose, /SCHOOL_DB_PASSWORD: \$\{SCHOOL_DB_PASSWORD:\?/);
});

test("gateway sends API paths to Laravel before frontend fallback", () => {
  const caddy = read("deploy/staging/Caddyfile");
  const apiPosition = caddy.indexOf("@laravel path /api/*");
  const frontendPosition = caddy.indexOf("reverse_proxy frontend:3000");
  assert.ok(apiPosition >= 0);
  assert.ok(frontendPosition > apiPosition);
  assert.match(caddy, /Strict-Transport-Security/);
});

test("all connected workspaces use the build-time staging API origin", () => {
  const directWorkspaces = [
    "app/sis-workspace.tsx",
    "app/academic-operations-workspace.tsx",
    "app/admissions-finance-workspace.tsx",
    "app/lms-communications-workspace.tsx",
  ];
  for (const workspace of directWorkspaces) {
    assert.match(read(workspace), /baseUrl: defaultRuntimeBaseUrl\(\)/, workspace);
  }
  assert.match(read("app/school-session.tsx"), /baseUrl: defaultRuntimeBaseUrl\(\)/);
  for (const workspace of [
    "app/operations-workspace.tsx",
    "app/student-care-workspace.tsx",
    "app/analytics-ai-workspace.tsx",
    "app/mobile-workspace.tsx",
    "app/release-workspace.tsx",
  ]) {
    assert.match(read(workspace), /useSchoolSession/, workspace);
  }
  const sharedModal = read("app/shared-school-session-modal.tsx");
  assert.match(sharedModal, /initialSchoolCredentials/);
  assert.doesNotMatch(sharedModal, /Laravel API URL/);
  assert.match(read("app/runtime-origin.ts"), /NEXT_PUBLIC_RUNTIME_API_URL/);
});

test("installer generates secrets and never embeds a usable credential", () => {
  const installer = read("deploy/staging/install.sh");
  const example = read(".env.staging.example");
  assert.match(installer, /openssl rand -base64 32/);
  assert.match(installer, /openssl rand -hex 32/);
  assert.doesNotMatch(example, /sk-[A-Za-z0-9]/);
  assert.match(example, /GENERATE_A_LONG_RANDOM_PASSWORD/);
});

test("Dokploy topology delegates TLS and exposes only the internal gateway", () => {
  const compose = read("compose.dokploy.yaml");
  for (const service of ["gateway", "frontend", "postgres", "valkey", "migrate", "app", "worker", "scheduler"]) {
    assert.match(compose, new RegExp(`\\n  ${service}:`));
  }
  assert.match(compose, /dockerfile: docker\/gateway\/Dockerfile/);
  assert.match(compose, /dockerfile: docker\/postgres\/Dockerfile/);
  assert.match(compose, /expose:\n      - "8080"/);
  assert.doesNotMatch(compose, /\n    ports:/);
  assert.doesNotMatch(compose, /container_name:/);
  assert.doesNotMatch(compose, /\.\/deploy\/|\.\/docker\/postgres\/init/);
  assert.match(compose, /name: rektrs-school-staging-postgres/);
  assert.match(compose, /name: rektrs-school-staging-storage/);
});

test("Dokploy gateway routes API first without owning public TLS", () => {
  const caddy = read("docker/gateway/Caddyfile");
  const apiPosition = caddy.indexOf("@laravel path /api/*");
  const appPosition = caddy.indexOf("dynamic a app 8000");
  const frontendPosition = caddy.indexOf("dynamic a frontend 3000");
  assert.match(caddy, /auto_https off/);
  assert.match(caddy, /:8080/);
  assert.ok(apiPosition >= 0);
  assert.ok(appPosition > apiPosition);
  assert.ok(frontendPosition > appPosition);
  assert.match(caddy, /refresh 5s/);
  assert.match(read("docker/gateway/Dockerfile"), /EXPOSE 8080/);
  assert.match(read("docker/postgres/Dockerfile"), /COPY docker\/postgres\/init\/10-school-roles\.sh/);
});

test("Dokploy handoff fixes the deployment branch, compose path and secret boundary", () => {
  const guide = read("INSTALL-DOKPLOY.md");
  const generator = read("deploy/dokploy/generate-secrets.sh");
  assert.match(guide, /Branch \| `staging`/);
  assert.match(guide, /Compose path \| `.\/compose\.dokploy\.yaml`/);
  assert.match(guide, /Service \| `gateway`/);
  assert.match(guide, /Container port \| `8080`/);
  assert.match(generator, /openssl rand -base64 32/);
  assert.match(generator, /openssl rand -hex 32/);
  assert.doesNotMatch(guide, /sk-[A-Za-z0-9]/);
});
