#!/usr/bin/env node

import { readdir, readFile } from "node:fs/promises";

const repositoryRoot = new URL("../", import.meta.url);
const migrationDirectory = new URL("apps/platform/database/migrations/", repositoryRoot);
const migrations = (await readdir(migrationDirectory))
  .filter((name) => name.endsWith(".php"))
  .sort();
const tenantTables = new Set();

for (const migration of migrations) {
  const source = await readFile(new URL(migration, migrationDirectory), "utf8");
  const methods = new Map(
    [...source.matchAll(/(?:public|protected|private)\s+function\s+(\w+)\s*\([^)]*\)\s*(?::\s*[^\{]+)?\{([\s\S]*?)\n    \}/g)]
      .map(([, name, body]) => [name, body]),
  );
  const tenantScopedHelpers = new Set(
    [...methods]
      .filter(([, body]) => /(?:foreignUuid|uuid)\('tenant_id'\)/.test(body))
      .map(([name]) => name),
  );

  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  for (const match of source.matchAll(createTable)) {
    // Global intake is provisioned by a separate request-scoped policy.
    if (match[1] === "self_service_onboarding_requests") continue;
    const usesTenantScopedHelper = [...match[0].matchAll(/\$this->(\w+)\s*\(/g)]
      .some(([, helper]) => tenantScopedHelpers.has(helper));
    if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0]) || usesTenantScopedHelper) {
      tenantTables.add(match[1]);
    }
  }

  // Include every table explicitly enumerated by migrations that apply
  // forced RLS in a later loop instead of creating tables dynamically.
  if (/ALTER TABLE \{\$table\} ENABLE ROW LEVEL SECURITY/.test(source)) {
    for (const [, method] of source.matchAll(/foreach\s*\(\s*\$this->(\w+)\(\)\s+as\s+\$\w+\s*\)/g)) {
      const returned = methods.get(method)?.match(/return\s*\[([\s\S]*?)\];/);
      if (!returned) continue;
      for (const [, table] of returned[1].matchAll(/'([a-z][a-z0-9_]*)'/g)) {
        if (table !== "self_service_onboarding_requests") tenantTables.add(table);
      }
    }
  }

  // Include existing tables made tenant-owned by a later Schema::table call.
  const alterTable = /Schema::table\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  for (const match of source.matchAll(alterTable)) {
    const usesTenantScopedHelper = [...match[0].matchAll(/\$this->(\w+)\s*\(/g)]
      .some(([, helper]) => tenantScopedHelpers.has(helper));
    if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0]) || usesTenantScopedHelper) {
      tenantTables.add(match[1]);
    }
  }

  // Some migrations create a set of tables by iterating a method that returns
  // their literal names (for example tenantTables()). Resolve that source list.
  const tableLists = new Map();
  for (const [name, body] of methods) {
    const returned = body.match(/return\s*\[([\s\S]*?)\];/);
    if (!returned) continue;
    const names = [...returned[1].matchAll(/'([a-z][a-z0-9_]*)'/g)].map(([, table]) => table);
    if (names.length && names.every((table) => /^[a-z][a-z0-9_]*$/.test(table))) {
      tableLists.set(name, names);
    }
  }
  const dynamicCreate = /foreach\s*\(\s*\$this->(\w+)\s*\(\s*\)\s+as\s+\$\w+\s*\)\s*\{[\s\S]*?Schema::create\(\s*\$\w+\s*,/g;
  for (const loop of source.matchAll(dynamicCreate)) {
    for (const table of tableLists.get(loop[1]) ?? []) {
      if (table !== "self_service_onboarding_requests") tenantTables.add(table);
    }
  }

  // Literal foreach lists can declare several identically scoped tables.
  const loopCreate = /foreach\s*\(\s*\[([^\]]+)\]\s+as\s+(\$\w+)\s*\)\s*\{\s*Schema::create\(\s*(\$\w+)\s*,[\s\S]*?\n\s*\}\);/g;
  for (const loop of source.matchAll(loopCreate)) {
    if (loop[2] !== loop[3] || !/(?:foreignUuid|uuid)\('tenant_id'\)/.test(loop[0])) continue;
    if (!/^\s*'[a-z][a-z0-9_]*'\s*(?:,\s*'[a-z][a-z0-9_]*'\s*)*,?\s*$/.test(loop[1])) {
      throw new Error("Unsupported tenant table list in " + migration);
    }
    for (const [, table] of loop[1].matchAll(/'([a-z][a-z0-9_]*)'/g)) {
      if (table !== "self_service_onboarding_requests") tenantTables.add(table);
    }
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
