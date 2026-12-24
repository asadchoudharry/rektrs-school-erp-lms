import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [
  composerLock,
  frontendLock,
  database,
  phpunit,
  compose,
  dockerfile,
  roleInit,
  tenantScope,
  middleware,
  queueProbe,
  migration,
  runtimeTests,
  sisRlsTest,
  routes,
  bootstrap,
  invitationAccess,
  workflow,
  acceptanceScript,
  evidenceVerifier,
  tenantTableManifest,
  workerProbeCommand,
  caddyfile,
] = await Promise.all([
  read("apps/platform/composer.lock"),
  read("apps/platform/package-lock.json"),
  read("apps/platform/config/database.php"),
  read("apps/platform/phpunit.xml"),
  read("compose.runtime.yaml"),
  read("docker/platform/Dockerfile"),
  read("docker/postgres/init/10-school-roles.sh"),
  read("apps/platform/app/Support/Tenancy/PostgresTenantScope.php"),
  read("apps/platform/app/Http/Middleware/ResolveTenantContext.php"),
  read("apps/platform/app/Jobs/Runtime/RecordRuntimeProbe.php"),
  read("apps/platform/database/migrations/2026_07_31_100000_enforce_runtime_tenant_boundaries.php"),
  read("apps/platform/tests/Feature/RuntimeIsolationTest.php"),
  read("apps/platform/tests/Feature/SisTenantIsolationTest.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/bootstrap/app.php"),
  read("apps/platform/app/Http/Middleware/RequireInvitationAccess.php"),
  read(".github/workflows/platform-runtime.yml"),
  read("scripts/runtime-acceptance.sh"),
  read("scripts/verify-runtime-evidence.sh"),
  read("scripts/expected-tenant-tables.mjs"),
  read("apps/platform/app/Console/Commands/VerifyRuntimeWorker.php"),
  read("docker/platform/Caddyfile"),
]);

test("Laravel and frontend dependency graphs are reproducibly locked", () => {
  const composer = JSON.parse(composerLock);
  const frontend = JSON.parse(frontendLock);

  assert.equal(composer._readme[0], "This file locks the dependencies of your project to a known state");
  assert.ok(composer.packages.some((dependency) => dependency.name === "laravel/framework"));
  assert.ok(frontend.lockfileVersion >= 3);
});

test("runtime definition locks exact versions and records immutable image identities", () => {
  const workerService = compose.split("\n  worker:\n")[1].split("\n  scheduler:\n")[0];
  const schedulerService = compose.split("\n  scheduler:\n")[1].split("\n  migrate:\n")[0];

  assert.match(dockerfile, /^# syntax=docker\/dockerfile:1\.7@sha256:[0-9a-f]{64}$/m);
  assert.match(compose, /postgres:17\.10-bookworm@sha256:[0-9a-f]{64}/);
  assert.match(compose, /valkey\/valkey:9\.1\.1-trixie@sha256:[0-9a-f]{64}/);
  assert.match(dockerfile, /node:24\.14\.0-bookworm-slim@sha256:[0-9a-f]{64}/);
  assert.match(dockerfile, /composer:2\.10\.2@sha256:[0-9a-f]{64}/);
  assert.match(dockerfile, /dunglas\/frankenphp:1\.12\.6-php8\.5-bookworm@sha256:[0-9a-f]{64}/);
  assert.deepEqual(
    [...compose.matchAll(/^\s*image:\s*(\S+)/gm)].map((match) => match[1]).every((image) => /@sha256:[0-9a-f]{64}$/.test(image)),
    true,
  );
  assert.deepEqual(
    [...dockerfile.matchAll(/^FROM\s+(\S+)/gm)]
      .map((match) => match[1])
      .filter((image) => image !== "php-base")
      .every((image) => /@sha256:[0-9a-f]{64}$/.test(image)),
    true,
  );
  assert.match(dockerfile, /pdo_pgsql/);
  assert.match(dockerfile, /redis/);
  assert.match(compose, /artisan queue:work/);
  assert.match(compose, /artisan schedule:work/);
  assert.match(workerService, /healthcheck:[\s\S]*artisan queue:work/);
  assert.match(schedulerService, /healthcheck:[\s\S]*artisan schedule:work/);
});

test("runtime test image includes aggregate wiring sources and a bounded PHP memory budget", () => {
  const development = dockerfile.split("FROM php-base AS development")[1].split("FROM php-base AS production")[0];
  const production = dockerfile.split("FROM php-base AS production")[1];
  assert.match(development, /COPY scripts \/scripts/);
  assert.match(development, /COPY scripts\/acceptance \.\/scripts\/acceptance/);
  assert.match(development, /memory_limit=1G/);
  assert.match(development, /\/usr\/local\/etc\/php\/conf\.d\/99-school-test-memory\.ini/);
  assert.match(development, /ini_get\("memory_limit"\) !== "1G"/);
  assert.doesNotMatch(production, /COPY scripts(?:\/acceptance)? |memory_limit=1G/);
  assert.equal([...workflow.matchAll(/scripts\/acceptance\/\*\*/g)].length, 2);
});

test("application and test configuration fail closed on PostgreSQL", () => {
  assert.match(database, /'default' => env\('DB_CONNECTION', 'pgsql'\)/);
  assert.deepEqual([...database.matchAll(/'driver' => '([^']+)'/g)].map((match) => match[1]), ["pgsql"]);
  assert.match(phpunit, /name="DB_CONNECTION" value="pgsql"/);
  assert.doesNotMatch(`${database}\n${phpunit}`, /sqlite/i);
});

test("database role and every tenant table are protected beneath Eloquent", () => {
  for (const control of ["NOSUPERUSER", "NOCREATEDB", "NOCREATEROLE", "NOBYPASSRLS"]) {
    assert.ok(roleInit.includes(control), control);
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /DROP POLICY/);
  assert.match(migration, /CREATE POLICY tenant_isolation/);
  assert.match(migration, /information_schema\.columns/);
  assert.match(migration, /column_name = 'tenant_id'/);
  assert.match(runtimeTests, /rolbypassrls/);
  assert.match(runtimeTests, /raw SQL, HTTP, cache and queued work/);
  assert.doesNotMatch(sisRlsTest, /markTestSkipped/);
});

test("tenant scope survives transaction boundaries and is always cleared", () => {
  assert.match(tenantScope, /set_config\('app\.tenant_id', \?, false\)/);
  assert.match(tenantScope, /set_config\('app\.tenant_id', '', false\)/);
  assert.match(middleware, /finally\s*\{\s*\$this->databaseScope->clear\(\)/s);
  assert.match(queueProbe, /finally\s*\{\s*\$databaseScope->clear\(\)/s);
  assert.doesNotMatch(`${middleware}\n${queueProbe}`, /set_config\('app\.tenant_id', \?, true\)/);
});

test("authenticated tenant selection is membership-bound with explicit entry exceptions", () => {
  assert.doesNotMatch(
    routes,
    /middleware\(\['auth:sanctum', 'tenant\.context'\]\)/,
  );
  assert.match(routes, /'tenant\.context', 'tenant\.access'/);
  assert.match(routes, /'tenant\.context', 'tenant\.invitation'/);
  assert.match(routes, /'tenant\.context', 'tenant\.membership'/);
  assert.match(bootstrap, /prependToPriorityList\(\s*SubstituteBindings::class,\s*ResolveTenantContext::class/s);
  assert.match(invitationAccess, /hash_equals\(\$invitation->token_hash/);
  assert.match(invitationAccess, /recipient_email_hash/);
  assert.match(runtimeTests, /Sanctum::actingAs\(\$tenantA\['actor'\],\s*\["tenant:\{\$tenantA\['tenant_id'\]\}",\s*'tenant:access'\]\)/);
  assert.match(runtimeTests, /->assertForbidden\(\)/);
});

test("one CI command executes migration, quality, queue, rollback and reapply evidence", () => {
  assert.match(workflow, /actions\/checkout@[0-9a-f]{40}/);
  assert.match(workflow, /actions\/upload-artifact@[0-9a-f]{40}/);
  assert.match(workflow, /bash scripts\/runtime-acceptance\.sh/);
  assert.match(workflow, /bash scripts\/verify-runtime-evidence\.sh artifacts\/runtime-acceptance/);
  assert.match(workflow, /if: always\(\)/);
  assert.match(workflow, /retention-days: 90/);
  assert.match(workflow, /platform-runtime-\$\{\{ github\.sha \}\}-\$\{\{ github\.run_id \}\}/);
  assert.match(workflow, /path: artifacts\/runtime-acceptance\//);
  assert.match(workflow, /if-no-files-found: error/);
  assert.match(acceptanceScript, /up -d postgres valkey/);
  assert.match(acceptanceScript, /down --volumes --remove-orphans/);
  assert.match(acceptanceScript, /up -d app worker scheduler/);
  assert.match(acceptanceScript, /run --rm migrate/);
  assert.match(acceptanceScript, /run --rm test/);
  assert.match(acceptanceScript, /migrate:rollback --step=1 --force/);
  assert.match(acceptanceScript, /migrate:status/);
  assert.match(acceptanceScript, /capture_evidence/);
  assert.match(acceptanceScript, /commit_sha=\$commit_sha/);
  assert.match(acceptanceScript, /checksum_exit_code=\$checksum_exit_code/);
  assert.match(acceptanceScript, /rolsuper, rolbypassrls/);
  assert.match(acceptanceScript, /migration-manifest\.txt/);
  assert.match(acceptanceScript, /rls-policy-inventory\.txt/);
  assert.match(acceptanceScript, /runtime:worker-probe/);
  assert.match(acceptanceScript, /service-health\.txt/);
  assert.match(acceptanceScript, /sha256sum/);
  assert.match(runtimeTests, /queue:work/);
  assert.match(runtimeTests, /Queue::connection\('redis'\)->size\('runtime'\)/);
  assert.match(evidenceVerifier, /sha256sum --check --strict SHA256SUMS/);
  assert.match(evidenceVerifier, /actual_commit.*expected_commit/);
  assert.match(evidenceVerifier, /school_app\|f\|f/);
  assert.match(evidenceVerifier, /migration status contains pending migrations/);
  assert.match(evidenceVerifier, /exact expected migration set/);
  assert.match(evidenceVerifier, /exact tenant-table source manifest/);
  assert.match(evidenceVerifier, /comm -23/);
  assert.match(evidenceVerifier, /comm -13/);
  assert.match(evidenceVerifier, /Expected source tenant table count/);
  assert.match(evidenceVerifier, /exact canonical forced-RLS policy/);
  assert.match(evidenceVerifier, /persistent worker receipt/);
  assert.match(evidenceVerifier, /Valkey health result is not PONG/);
  assert.match(tenantTableManifest, /tenantTablesIn/);
  const tenantTableNames = execFileSync(process.execPath, ["scripts/expected-tenant-tables.mjs"], { encoding: "utf8" }).trim().split("\n");
  for (const table of [
    "cafeteria_meal_plans", "cafeteria_menu_items", "cafeteria_menus",
    "question_bank_assemblies", "question_bank_blueprints", "question_bank_item_results", "question_bank_items",
    "sports", "staff_digital_id_print_batches", "student_digital_id_print_batches",
    "team_memberships", "teams",
  ]) assert.ok(tenantTableNames.includes(table), table);
  assert.match(workerProbeCommand, /RecordRuntimeProbe::dispatch/);
  assert.match(workerProbeCommand, /RuntimeProbeReceipt::query/);
  assert.match(dockerfile, /USER www-data/);
  assert.match(dockerfile, /HEALTHCHECK/);
  assert.match(dockerfile, /frankenphp.*run/);
  assert.doesNotMatch(dockerfile.split("FROM php-base AS production")[1], /artisan.*serve/);
  assert.match(caddyfile, /php_server/);
});
