#!/usr/bin/env node

import assert from "node:assert/strict";
import { readdir, readFile } from "node:fs/promises";
import { resolve } from "node:path";
import { pathToFileURL } from "node:url";

function addNames(target, source) {
  for (const item of source.matchAll(/[\'\"]([a-z][a-z0-9_]*)[\'\"]/g)) {
    target.add(item[1]);
  }
}

export function extractTenantTablesFromMigration(source) {
  const tables = new Set();
  const createTable = /Schema::create\(\s*[\'\"]([^\'\"]+)[\'\"]\s*,[\s\S]*?\}\);/g;
  let match;

  while ((match = createTable.exec(source)) !== null) {
    if (match[1] === "self_service_onboarding_requests") continue;
    if (/(?:foreignUuid|uuid)\(\s*[\'\"]tenant_id[\'\"]\s*\)/.test(match[0])) {
      tables.add(match[1]);
    }
  }

  const sharedLists = /function\s+tenantTables\s*\(\s*\)\s*:\s*array\s*\{[\s\S]*?return\s*\[([\s\S]*?)\];\s*\}/g;
  while ((match = sharedLists.exec(source)) !== null) addNames(tables, match[1]);

  const inlineLists = /foreach\s*\(\s*\[([\s\S]*?)\]\s+as\s+\$[A-Za-z_]\w*\s*\)\s*\{([\s\S]*?)\}/g;
  while ((match = inlineLists.exec(source)) !== null) {
    if (/ENABLE ROW LEVEL SECURITY/.test(match[2])) addNames(tables, match[1]);
  }

  const assignedLists = /\$([A-Za-z_]\w*)\s*=\s*\[([\s\S]*?)\];/g;
  while ((match = assignedLists.exec(source)) !== null) {
    const loopPattern = new RegExp(
      "foreach\\\\s*\\\\(\\\\s*\\$" + match[1] + "\\\\s+as\\\\s+\\$[A-Za-z_]\\\\w*\\\\s*\\)\\\\s*\\\\{([\\\\s\\\\S]*?)\\\\}",
    );
    const loop = loopPattern.exec(source.slice(assignedLists.lastIndex));
    if (loop && /ENABLE ROW LEVEL SECURITY/.test(loop[1])) addNames(tables, match[2]);
  }

  return [...tables].sort();
}

function verifyParserWithSyntheticMigrations() {
  const fixture = [
    "Schema::create('owned_records', function (Blueprint $table): void {",
    "  $table->uuid('tenant_id');",
    "});",
    "private function tenantTables(): array { return ['shared_records', 'shared_receipts']; }",
    "foreach (['inline_records', 'inline_receipts'] as $table) {",
    "  DB::statement('ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY');",
    "}",
    "$tables = ['assigned_records', 'assigned_receipts'];",
    "foreach ($tables as $table) {",
    "  DB::statement('ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY');",
    "}",
  ].join("\n");
  assert.deepEqual(extractTenantTablesFromMigration(fixture), [
    "assigned_receipts", "assigned_records", "inline_receipts",
    "inline_records", "owned_records", "shared_receipts", "shared_records",
  ]);
  assert.deepEqual(
    extractTenantTablesFromMigration("Schema::create('self_service_onboarding_requests', function (Blueprint $table): void { $table->uuid('provisioned_tenant_id'); });"),
    [],
  );
}

async function main() {
  verifyParserWithSyntheticMigrations();
  const root = new URL("../", import.meta.url);
  const migrationDirectory = new URL("apps/platform/database/migrations/", root);
  const migrations = (await readdir(migrationDirectory))
    .filter((name) => name.endsWith(".php"))
    .sort();
  const tables = new Set();

  for (const migration of migrations) {
    const source = await readFile(new URL(migration, migrationDirectory), "utf8");
    for (const table of extractTenantTablesFromMigration(source)) tables.add(table);
  }

  if (tables.size === 0) throw new Error("No tenant-owned tables were discovered in the migration source.");
  process.stdout.write([...tables].sort().join("\n") + "\n");
}

if (process.argv[1] && pathToFileURL(resolve(process.argv[1])).href === import.meta.url) {
  await main();
}
