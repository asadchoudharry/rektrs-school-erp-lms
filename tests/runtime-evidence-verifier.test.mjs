import assert from "node:assert/strict";
import { createHash } from "node:crypto";
import { execFileSync, spawnSync } from "node:child_process";
import { mkdtemp, readdir, readFile, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { fileURLToPath } from "node:url";
import test from "node:test";
import { discoverTenantTables } from "../scripts/expected-tenant-tables.mjs";

const root = new URL("../", import.meta.url);
const verifier = fileURLToPath(new URL("scripts/verify-runtime-evidence.sh", root));
const tenantTableManifest = fileURLToPath(new URL("scripts/expected-tenant-tables.mjs", root));
const currentArtifact = fileURLToPath(new URL("artifacts/runtime-acceptance", root));
const head = execFileSync("git", ["rev-parse", "HEAD"], {
  cwd: fileURLToPath(root),
  encoding: "utf8",
}).trim();
const commit = "a".repeat(40);
const runId = "9001001";
const composeProject = `school-erp-${runId}-${commit.slice(0, 12)}`;
const migrationDirectory = new URL("apps/platform/database/migrations/", root);
const migrationFiles = (await readdir(migrationDirectory))
  .filter((name) => name.endsWith(".php"))
  .sort();
const migrationManifest = `${(await Promise.all(migrationFiles.map(async (name) => {
  const bytes = await readFile(new URL(name, migrationDirectory));
  return `${createHash("sha256").update(bytes).digest("hex")}  apps/platform/database/migrations/${name}`;
}))).join("\n")}\n`;
const migrationStatus = `${migrationFiles
  .map((name) => `${name.replace(/\.php$/, "")}  [1] Ran`)
  .join("\n")}\n`;
const tenantTables = execFileSync("node", [tenantTableManifest], {
  cwd: fileURLToPath(root),
  encoding: "utf8",
}).trim().split("\n");
const canonicalPolicy = "((tenant_id)::text=nullif(current_setting('app.tenant_id'::text,true),''::text))";
const rlsInventory = `${tenantTables
  .map((table) => `${table}|t|t|1|tenant_isolation|PERMISSIVE|ALL|${canonicalPolicy}|${canonicalPolicy}`)
  .join("\n")}\n`;
const evidenceFiles = [
  "app-health.txt",
  "database-summary.txt",
  "images.txt",
  "migration-manifest.txt",
  "migration-status.txt",
  "result.env",
  "rls-policy-inventory.txt",
  "role-and-rls.txt",
  "runtime-acceptance.log",
  "scheduler-health.txt",
  "service-health.txt",
  "service-logs.txt",
  "services.txt",
  "valkey.txt",
  "worker-probe.txt",
];

const defaults = {
  "app-health.txt": "Application up\n",
  "database-summary.txt": "Connection: pgsql\nDatabase: school\nPostgreSQL 17.10\n",
  "images.txt": [
    `school-app|sha256:${"1".repeat(64)}|local`,
    `postgres:17.10-bookworm@sha256:${"2".repeat(64)}|sha256:${"3".repeat(64)}|postgres@sha256:${"2".repeat(64)}`,
    `valkey/valkey:9.1.1-trixie@sha256:${"4".repeat(64)}|sha256:${"5".repeat(64)}|valkey/valkey@sha256:${"4".repeat(64)}`,
  ].join("\n") + "\n",
  "migration-manifest.txt": migrationManifest,
  "migration-status.txt": migrationStatus,
  "rls-policy-inventory.txt": rlsInventory,
  "role-and-rls.txt": "school_app|f|f\n",
  "runtime-acceptance.log": `Runtime acceptance commit: ${commit}\nRuntime acceptance compose project: ${composeProject}\nRuntime acceptance completed.\n`,
  "scheduler-health.txt": "model:prune  0 0 * * *\n",
  "service-health.txt": "app|running|healthy\npostgres|running|healthy\nscheduler|running|healthy\nvalkey|running|healthy\nworker|running|healthy\n",
  "service-logs.txt": "postgres ready\nvalkey ready\n",
  "services.txt": "app postgres scheduler valkey worker running\n",
  "valkey.txt": "PONG\n",
  "worker-probe.txt": `worker-probe|processed|${"6".repeat(64)}\n`,
};

function result(overrides = {}) {
  return `${[
    "schema_version=2",
    "evidence_contract=r1h",
    "status=passed",
    "exit_code=0",
    "gate_exit_code=0",
    "evidence_exit_code=0",
    "checksum_exit_code=0",
    `commit_sha=${commit}`,
    `workflow_run_id=${runId}`,
    `compose_project=${composeProject}`,
    `migration_count=${migrationFiles.length}`,
    "started_at_utc=2026-07-31T10:00:00Z",
    "completed_at_utc=2026-07-31T10:05:00Z",
  ].map((line) => {
    const [key] = line.split("=", 1);
    return Object.hasOwn(overrides, key) ? `${key}=${overrides[key]}` : line;
  }).join("\n")}\n`;
}

async function makeEvidence(overrides = {}, resultOverrides = {}) {
  const directory = await mkdtemp(`${tmpdir()}/school-runtime-evidence-`);
  const contents = { ...defaults, ...overrides, "result.env": result(resultOverrides) };

  for (const name of evidenceFiles) {
    await writeFile(`${directory}/${name}`, contents[name]);
  }

  const checksums = [];
  for (const name of evidenceFiles) {
    const bytes = await readFile(`${directory}/${name}`);
    checksums.push(`${createHash("sha256").update(bytes).digest("hex")}  ${name}`);
  }
  await writeFile(`${directory}/SHA256SUMS`, `${checksums.join("\n")}\n`);

  return directory;
}

function verify(directory, expectedCommit = commit, expectedRunId = runId) {
  return spawnSync("bash", [verifier, directory, expectedCommit, expectedRunId], {
    encoding: "utf8",
  });
}

test("literal foreach and Blueprint helper declarations produce every tenant table", () => {
  const migration = `
    foreach (['fixture_loop_a', 'fixture_loop_b'] as $name) {
        Schema::create($name, function (Blueprint $blueprint) use ($name): void {
            $blueprint->uuid('tenant_id');
        });
    }
    Schema::create('fixture_helper', function (Blueprint $table): void {
        $this->scopeColumns($table);
    });
    Schema::create('fixture_global', function (Blueprint $table): void {
        $table->uuid('id');
    });
    private function scopeColumns(Blueprint $table): void
    {
        $table->foreignUuid('tenant_id');
    }
  `;
  assert.deepEqual([...discoverTenantTables(migration)].sort(), [
    "fixture_helper", "fixture_loop_a", "fixture_loop_b",
  ]);
});

test("unresolved dynamic table declarations fail closed", () => {
  const migration = `
    foreach ($this->tableNames() as $name) {
        Schema::create($name, function (Blueprint $table): void {
            $table->uuid('tenant_id');
        });
    }
  `;
  assert.throws(() => discoverTenantTables(migration), /unresolved Schema::create table variable/);
});

test("unresolved Blueprint helpers fail closed", () => {
  const migration = `
    Schema::create('fixture_unknown', function (Blueprint $table): void {
        $this->unknownColumns($table);
    });
  `;
  assert.throws(() => discoverTenantTables(migration), /unresolved Blueprint helper/);
});

test("migration manifest includes tenant ownership declared through shared columns and literal loops", () => {
  for (const table of [
    "cafeteria_menus", "cafeteria_menu_items", "cafeteria_meal_plans",
    "sports", "teams", "team_memberships",
    "question_bank_items", "question_bank_blueprints",
    "question_bank_assemblies", "question_bank_item_results",
    "student_digital_id_print_batches", "staff_digital_id_print_batches",
  ]) {
    assert.ok(tenantTables.includes(table), table);
  }
  assert.ok(!tenantTables.includes("self_service_onboarding_requests"));
});

test("a missing shared-column table is rejected even with valid checksums", async () => {
  const directory = await makeEvidence({
    "rls-policy-inventory.txt": rlsInventory.split("\n")
      .filter((line) => !line.startsWith("cafeteria_menus|")).join("\n"),
  });
  assert.notEqual(verify(directory).status, 0);
});

test("an unexpected tenant table is rejected even with valid checksums", async () => {
  const directory = await makeEvidence({
    "rls-policy-inventory.txt": rlsInventory + "unexpected_table|t|t|1|tenant_isolation|PERMISSIVE|ALL|" +
      canonicalPolicy + "|" + canonicalPolicy + "\n",
  });
  assert.notEqual(verify(directory).status, 0);
});

test("synthetic complete runtime evidence is promotable", async () => {
  const directory = await makeEvidence();
  const verification = verify(directory);
  assert.equal(verification.status, 0, verification.stderr);
  assert.match(verification.stdout, /Runtime evidence verified/);
});

test("tenant table manifest includes helper-scoped and dynamically created tenant tables", () => {
  const dynamicTenantTables = [
    "cafeteria_meal_plans",
    "cafeteria_menu_items",
    "cafeteria_menus",
    "question_bank_assemblies",
    "question_bank_blueprints",
    "question_bank_item_results",
    "question_bank_items",
    "sports",
    "staff_digital_id_print_batches",
    "student_digital_id_print_batches",
    "team_memberships",
    "teams",
  ];

  assert.deepEqual(
    dynamicTenantTables.filter((table) => tenantTables.includes(table)),
    dynamicTenantTables,
  );
  assert.equal(tenantTables.includes("self_service_onboarding_requests"), false);
});

test("the current failed local artifact is rejected", () => {
  const verification = verify(currentArtifact, head, runId);
  assert.notEqual(verification.status, 0);
});

test("stale commit evidence is rejected even with valid checksums", async () => {
  const directory = await makeEvidence({}, { commit_sha: "b".repeat(40) });
  assert.notEqual(verify(directory).status, 0);
});

test("tampered evidence is rejected", async () => {
  const directory = await makeEvidence();
  await writeFile(`${directory}/valkey.txt`, "PONG\ntampered\n");
  assert.notEqual(verify(directory).status, 0);
});

test("pending migrations are rejected", async () => {
  const directory = await makeEvidence({
    "migration-status.txt": migrationStatus.replace("[1] Ran", "Pending"),
  });
  assert.notEqual(verify(directory).status, 0);
});

test("a privileged database role is rejected", async () => {
  const directory = await makeEvidence({ "role-and-rls.txt": "school_app|t|f\n" });
  assert.notEqual(verify(directory).status, 0);
});

test("an incomplete migration manifest is rejected", async () => {
  const directory = await makeEvidence({
    "migration-manifest.txt": migrationManifest.split("\n").slice(0, -2).join("\n") + "\n",
  });
  assert.notEqual(verify(directory).status, 0);
});

test("a missing tenant table is rejected from the RLS inventory", async () => {
  const directory = await makeEvidence({
    "rls-policy-inventory.txt": rlsInventory.split("\n").slice(0, -2).join("\n") + "\n",
  });
  assert.notEqual(verify(directory).status, 0);
});

test("a drifted RLS policy predicate is rejected", async () => {
  const directory = await makeEvidence({
    "rls-policy-inventory.txt": rlsInventory.replace(canonicalPolicy, `${canonicalPolicy}ortrue`),
  });
  assert.notEqual(verify(directory).status, 0);
});

test("an RLS predicate containing the canonical tokens plus OR true is rejected", async () => {
  const directory = await makeEvidence({
    "rls-policy-inventory.txt": rlsInventory.replace(
      `|${canonicalPolicy}|${canonicalPolicy}`,
      `|(${canonicalPolicy}ortrue)|${canonicalPolicy}`,
    ),
  });
  assert.notEqual(verify(directory).status, 0);
});

test("a failed Valkey health response is rejected", async () => {
  const directory = await makeEvidence({ "valkey.txt": "NOAUTH\n" });
  assert.notEqual(verify(directory).status, 0);
});

test("local workflow evidence is rejected", async () => {
  const directory = await makeEvidence({}, { workflow_run_id: "local" });
  assert.notEqual(verify(directory).status, 0);
});

test("a stale compose project is rejected", async () => {
  const directory = await makeEvidence({}, { compose_project: "school-erp-stale" });
  assert.notEqual(verify(directory).status, 0);
});

test("a missing persistent service is rejected", async () => {
  const directory = await makeEvidence({
    "service-health.txt": defaults["service-health.txt"].replace("worker|running|healthy\n", ""),
  });
  assert.notEqual(verify(directory).status, 0);
});

test("a mutable database image identity is rejected", async () => {
  const directory = await makeEvidence({
    "images.txt": defaults["images.txt"].replace(/postgres@sha256:[0-9a-f]{64}/, "local"),
  });
  assert.notEqual(verify(directory).status, 0);
});

test("a missing persistent-worker receipt is rejected", async () => {
  const directory = await makeEvidence({ "worker-probe.txt": "worker-probe|dispatched|pending\n" });
  assert.notEqual(verify(directory).status, 0);
});

test("source manifest includes both loop-declared Digital ID print batch tables", () => {
  assert.ok(tenantTables.includes("student_digital_id_print_batches"));
  assert.ok(tenantTables.includes("staff_digital_id_print_batches"));
});

test("a missing helper-created tenant table is rejected despite valid remaining policies", async () => {
  const directory = await makeEvidence({
    "rls-policy-inventory.txt": rlsInventory.split("\n")
      .filter((line) => !line.startsWith("cafeteria_menus|")).join("\n"),
  });
  const verification = verify(directory);
  assert.notEqual(verification.status, 0);
  assert.match(verification.stderr, /exact tenant-table source manifest/);
});

test("an unexpected tenant table is rejected even with a valid canonical policy", async () => {
  const directory = await makeEvidence({
    "rls-policy-inventory.txt": rlsInventory +
      `unexpected_tenant_table|t|t|1|tenant_isolation|PERMISSIVE|ALL|${canonicalPolicy}|${canonicalPolicy}\n`,
  });
  const verification = verify(directory);
  assert.notEqual(verification.status, 0);
  assert.match(verification.stderr, /exact tenant-table source manifest/);
});
