import assert from "node:assert/strict";
import { existsSync, readFileSync, readdirSync } from "node:fs";
import test from "node:test";

const read = (path) => readFileSync(new URL("../" + path, import.meta.url), "utf8");

test("the repository has no Vercel deployment configuration or workflow", () => {
  const workflows = readdirSync(new URL("../.github/workflows/", import.meta.url));
  assert.equal(existsSync(new URL("../vercel.json", import.meta.url)), false);
  assert.equal(existsSync(new URL("../now.json", import.meta.url)), false);
  assert.equal(existsSync(new URL("../.vercel", import.meta.url)), false);
  assert.equal(workflows.some((name) => /vercel/i.test(name)), false);
  assert.match(read(".gitignore"), /^\.vercel$/m);
  assert.doesNotMatch(read("deploy/dokploy/healthcheck.sh"), /x-vercel-id/i);
});

test("Dokploy Compose owns the complete internal VPS service graph", () => {
  const compose = read("compose.dokploy.yaml");
  for (const service of ["gateway", "frontend", "postgres", "valkey", "migrate", "app", "worker", "scheduler"]) {
    assert.match(compose, new RegExp("\\n  " + service + ":\\n"), service);
  }
  assert.match(compose, /expose:\n      - "8080"/);
  assert.doesNotMatch(compose, /^\s+ports:/m);
  assert.doesNotMatch(compose, /container_name:/);
  assert.match(compose, /dockerfile: docker\/gateway\/Dockerfile/);
  assert.match(compose, /dockerfile: docker\/postgres\/Dockerfile/);
  assert.match(compose, /DB_HOST: postgres/);
  assert.match(compose, /DB_USERNAME: school_app/);
  assert.match(compose, /CACHE_STORE: redis/);
  assert.match(compose, /QUEUE_CONNECTION: redis/);
  assert.match(compose, /SESSION_DRIVER: redis/);
  assert.match(compose, /REDIS_HOST: valkey/);
  assert.match(compose, /service_completed_successfully/);
  assert.match(compose, /name: rektrs-school-staging-postgres/);
  assert.match(compose, /name: rektrs-school-staging-valkey/);
  assert.match(compose, /name: rektrs-school-staging-storage/);
});

test("Docker images provide the Laravel, PostgreSQL, Valkey and Vinext runtime", () => {
  const frontend = read("docker/frontend/Dockerfile");
  const platform = read("docker/platform/Dockerfile");
  const postgres = read("docker/postgres/Dockerfile");
  const roleInit = read("docker/postgres/init/10-school-roles.sh");
  const compose = read("compose.dokploy.yaml");

  assert.match(frontend, /node:24\./);
  assert.match(frontend, /vinext build/);
  assert.match(frontend, /dist\/standalone/);
  assert.match(platform, /frankenphp:.*php8\.5/);
  assert.match(platform, /pdo_pgsql/);
  assert.match(platform, /redis-6\.3\.0/);
  assert.match(platform, /pcntl/);
  const developmentStage = platform.split("FROM php-base AS development")[1]?.split("FROM php-base AS production")[0] ?? "";
  assert.match(developmentStage, /memory_limit=512M/);
  assert.match(developmentStage, /COPY scripts\/acceptance \.\/scripts\/acceptance/);
  const aggregateWiring = read("apps/platform/tests/Unit/AcceptanceAggregateWiringTest.php");
  assert.match(aggregateWiring, /is_file\(\$root\.'\/scripts\/acceptance\/run\.mjs'\)/);
  assert.match(aggregateWiring, /dirname\(__DIR__, 2\)/);
  assert.match(postgres, /postgres:17\.10-bookworm@sha256:/);
  assert.match(postgres, /10-school-roles\.sh/);
  assert.match(roleInit, /NOSUPERUSER/);
  assert.match(roleInit, /NOBYPASSRLS/);
  assert.match(compose, /valkey\/valkey:9\.1\.1-trixie@sha256:/);
  assert.match(compose, /valkey-cli.*ping/);
});

test("Dokploy gateway delegates TLS and routes Laravel before frontend fallback", () => {
  const caddy = read("docker/gateway/Caddyfile");
  const apiPosition = caddy.indexOf("@laravel path /api/*");
  const appPosition = caddy.indexOf("dynamic a app 8000");
  const frontendPosition = caddy.indexOf("dynamic a frontend 3000");

  assert.match(caddy, /auto_https off/);
  assert.match(caddy, /:8080/);
  assert.ok(apiPosition >= 0);
  assert.ok(appPosition > apiPosition);
  assert.ok(frontendPosition > appPosition);
  assert.match(caddy, /\/school-owner\/onboarding/);
  assert.match(read("docker/gateway/Dockerfile"), /EXPOSE 8080/);
});

test("Dokploy deployment guide and canonical verification workflows agree", () => {
  const guide = read("INSTALL-DOKPLOY.md");
  const sourceWorkflow = read(".github/workflows/source-quality.yml");
  const runtimeWorkflow = read(".github/workflows/platform-runtime.yml");
  const liveSmoke = read(".github/workflows/staging-live-smoke.yml");
  const healthcheck = read("deploy/dokploy/healthcheck.sh");

  assert.ok(guide.includes("Branch | " + String.fromCharCode(96) + "staging"));
  assert.ok(guide.includes("Compose path | " + String.fromCharCode(96) + "./compose.dokploy.yaml"));
  assert.ok(guide.includes("Container port | " + String.fromCharCode(96) + "8080"));
  assert.match(guide, /Dokploy is the only supported staging/);
  assert.match(guide, /Vercel is not an intended or supported target/);
  assert.match(sourceWorkflow, /docker compose -f compose\.dokploy\.yaml config --quiet/);
  assert.match(sourceWorkflow, /bash -n deploy\/dokploy\/generate-secrets\.sh deploy\/dokploy\/healthcheck\.sh/);
  assert.match(runtimeWorkflow, /bash scripts\/runtime-acceptance\.sh/);
  assert.match(runtimeWorkflow, /scripts\/verify-runtime-evidence\.sh/);
  assert.match(liveSmoke, /STAGING_DOMAIN: staging\.rektrs\.com/);
  assert.match(liveSmoke, /deploy\/dokploy\/healthcheck\.sh/);
  for (const path of ["/up", "/", "/start-school", "/dashboard"]) {
    assert.ok(healthcheck.includes('probe "' + path + '"'), path);
  }
  assert.doesNotMatch(healthcheck, /x-vercel-id/i);
});

test("retired standalone Compose cannot start or compete with Dokploy by default", () => {
  const compose = read("compose.staging.yaml");
  const install = read("deploy/staging/install.sh");
  const bootstrap = read("deploy/staging/bootstrap-owner.sh");
  const healthcheck = read("deploy/staging/healthcheck.sh");
  const backup = read("deploy/staging/backup.sh");
  const retiredGuide = read("INSTALL-STAGING.md");
  const profileCount = (compose.match(/profiles: \["legacy-standalone"\]/g) ?? []).length;

  assert.equal(profileCount, 6);
  assert.match(install, /retired and intentionally disabled/);
  assert.match(install, /exit 64/);
  assert.match(bootstrap, /retired and intentionally disabled/);
  assert.match(bootstrap, /exit 64/);
  assert.match(healthcheck, /deploy\/dokploy\/healthcheck\.sh/);
  assert.match(backup, /ALLOW_LEGACY_STAGING_BACKUP/);
  assert.match(backup, /Dokploy Volume Backups/);
  assert.match(retiredGuide, /Retired standalone staging installer/);
  assert.match(retiredGuide, /only supported staging deployment is Dokploy/);
});

test("fresh SaaS deployment seeds no legacy school records", () => {
  const compose = read("compose.dokploy.yaml");
  const databaseSeeder = read("apps/platform/database/seeders/DatabaseSeeder.php");
  const planSeeder = read("apps/platform/database/seeders/SelfServicePlanSeeder.php");
  const freshSetup = read("docs/FRESH_SAAS_SETUP.md");

  assert.ok(compose.includes("SELF_SERVICE_ONBOARDING: " + String.fromCharCode(36, 123) + "SELF_SERVICE_ONBOARDING:-false}"));
  assert.match(databaseSeeder, /if \(config\('onboarding\.self_service'\)\)/);
  assert.match(databaseSeeder, /SelfServicePlanSeeder::class/);
  assert.match(planSeeder, /Plan::query\(\)->firstOrCreate/);
  assert.doesNotMatch(planSeeder, /Student|Guardian|Household|Enrollment/);
  assert.match(freshSetup, /Never import old/);
  assert.match(freshSetup, /No legacy import plan is needed/);
});

test("connected workspaces use the shared build-time API origin", () => {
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

test("retired standalone services are gated behind an explicit profile", () => {
  const compose = read("compose.staging.yaml");
  for (const service of ["gateway", "frontend", "postgres", "valkey", "migrate"]) {
    const marker = new RegExp("\\n  " + service + ":\\n");
    const section = compose.split(marker)[1]?.split(/\n  [a-z-]+:\n|\nvolumes:\n/)[0] ?? "";
    assert.match(section, /profiles: \["legacy-standalone"\]/, service);
  }
  assert.match(compose, /x-platform-service: &platform-service\n  profiles: \["legacy-standalone"\]/);
  assert.doesNotMatch(compose, /depends_on:\n\s+profiles:/);
});
