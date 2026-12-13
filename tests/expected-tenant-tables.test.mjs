import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { readFile, readdir } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import test from "node:test";

const manifest = fileURLToPath(new URL("../scripts/expected-tenant-tables.mjs", import.meta.url));

test("cafeteria tables using scopeColumns are included in the tenant table manifest", () => {
  const tables = new Set(execFileSync("node", [manifest], { encoding: "utf8" }).trim().split("\n"));

  assert.deepEqual(
    [...tables].filter((table) => table.startsWith("cafeteria_")).sort(),
    ["cafeteria_meal_plans", "cafeteria_menu_items", "cafeteria_menus"],
  );
});

test("tenant tables created through a migration tenantTables() helper are enumerated", () => {
  const tables = new Set(execFileSync("node", [manifest], { encoding: "utf8" }).trim().split("\n"));

  for (const table of [
    "release_migration_rehearsals",
    "release_migration_control_totals",
    "release_evidence_runs",
    "release_restore_drills",
    "release_uat_signoffs",
    "release_candidates",
    "release_cutover_plans",
    "release_cutover_steps",
    "release_decisions",
    "staff_attendance_registers",
    "staff_attendance_entries",
    "staff_attendance_corrections",
    "assessment_extensions",
    "online_assessment_attempts",
    "cbse_observations",
    "result_acknowledgements",
    "academic_operations_migration_batches",
    "academic_operations_migration_reviews",
    "academic_operation_outbox",
  ]) {
    assert.ok(tables.has(table), "missing dynamically created tenant table: " + table);
  }
});

test("every migration that creates tenant tables through a tenantTables() loop contributes its literal list", async () => {
  const directory = new URL("../apps/platform/database/migrations/", import.meta.url);
  const migrations = (await readdir(directory)).filter((name) => name.endsWith(".php"));
  const tables = new Set(execFileSync("node", [manifest], { encoding: "utf8" }).trim().split("\n"));

  for (const name of migrations) {
    const source = await readFile(new URL(name, directory), "utf8");
    const methodBodies = [...source.matchAll(/(?:public|protected|private)\s+function\s+(\w+)\s*\([^)]*\)\s*(?::\s*[^\{]+)?\{([\s\S]*?)\n    \}/g)];
    const lists = new Map(methodBodies.flatMap(([, method, body]) => {
      const returned = body.match(/return\s*\[([\s\S]*?)\];/);
      if (!returned) return [];
      const names = [...returned[1].matchAll(/'([a-z][a-z0-9_]*)'/g)].map(([, table]) => table);
      return names.length ? [[method, names]] : [];
    }));
    for (const [, method] of source.matchAll(/foreach\s*\(\s*\$this->(\w+)\s*\(\s*\)\s+as\s+\$\w+\s*\)/g)) {
      for (const table of lists.get(method) ?? []) {
        if (table !== "self_service_onboarding_requests") {
          assert.ok(tables.has(table), name + " omitted " + table + " from " + method);
        }
      }
    }
  }
});


test("forced-RLS tenantTables() lists are included in the migration-derived manifest", async () => {
  const directory = new URL("../apps/platform/database/migrations/", import.meta.url);
  const migrations = (await readdir(directory)).filter((name) => name.endsWith(".php"));
  const tables = new Set(execFileSync("node", [manifest], { encoding: "utf8" }).trim().split("\n"));

  for (const name of migrations) {
    const source = await readFile(new URL(name, directory), "utf8");
    if (!/ALTER TABLE \{\$table\} ENABLE ROW LEVEL SECURITY/.test(source)) continue;
    const methods = new Map([...source.matchAll(/(?:public|protected|private)\s+function\s+(\w+)\s*\([^)]*\)\s*(?::\s*[^\{]+)?\{([\s\S]*?)\n    \}/g)]
      .map(([, method, body]) => [method, body]));
    for (const [, method] of source.matchAll(/foreach\s*\(\s*\$this->(\w+)\(\)\s+as\s+\$\w+\s*\)/g)) {
      const returned = methods.get(method)?.match(/return\s*\[([\s\S]*?)\];/);
      if (!returned) continue;
      for (const [, table] of returned[1].matchAll(/'([a-z][a-z0-9_]*)'/g)) {
        if (table !== "self_service_onboarding_requests") {
          assert.ok(tables.has(table), name + " omitted forced-RLS table " + table);
        }
      }
    }
  }
});

test("Schema::table migrations that add tenant_id contribute their tables", async () => {
  const directory = new URL("../apps/platform/database/migrations/", import.meta.url);
  const migrations = (await readdir(directory)).filter((name) => name.endsWith(".php"));
  const tables = new Set(execFileSync("node", [manifest], { encoding: "utf8" }).trim().split("\n"));

  for (const name of migrations) {
    const source = await readFile(new URL(name, directory), "utf8");
    const alterTable = /Schema::table\('([^']+)'[\s\S]*?\n\s*\}\);/g;
    for (const match of source.matchAll(alterTable)) {
      if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0])) {
        assert.ok(tables.has(match[1]), name + " omitted tenant-owned table " + match[1]);
      }
    }
  }
});


test("inline Schema::create loops enumerate every tenant-owned question-bank, sports and print-batch table", () => {
  const tables = new Set(execFileSync("node", [manifest], { encoding: "utf8" }).trim().split("\n"));

  for (const table of [
    "question_bank_items",
    "question_bank_blueprints",
    "question_bank_assemblies",
    "question_bank_item_results",
    "sports",
    "teams",
    "team_memberships",
    "student_digital_id_print_batches",
    "staff_digital_id_print_batches",
  ]) {
    assert.ok(tables.has(table), "missing tenant table from inline Schema::create loop: " + table);
  }
});
