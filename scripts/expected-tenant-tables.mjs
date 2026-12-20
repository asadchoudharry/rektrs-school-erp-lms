#!/usr/bin/env node

import { readdir, readFile } from "node:fs/promises";
import { fileURLToPath } from "node:url";

export function discoverMigrationTenantTables(source, migration) {
  const tenantTables = new Set();
  const tenantScopedHelpers = new Set();
  const helperPattern = /\b(?:private|protected|public)\s+function\s+([A-Za-z_]\w*)\s*\([^)]*\)[^{]*\{([\s\S]*?)(?=\n\s{4}(?:private|protected|public)\s+function|\n};)/g;

  const declaresTenantId = (body) => /(?:foreignUuid|uuid)\(\s*'tenant_id'\s*\)/.test(body);
  const callsTenantHelper = (body) => [...body.matchAll(/\$this->([A-Za-z_]\w*)\s*\(/g)]
    .some((call) => tenantScopedHelpers.has(call[1]));
  const helpers = [...source.matchAll(helperPattern)];
  // Resolve nested helpers as well as direct tenant_id declarations.
  let previousSize;
  do {
    previousSize = tenantScopedHelpers.size;
    for (const [, name, body] of helpers) {
      if (declaresTenantId(body) || callsTenantHelper(body)) tenantScopedHelpers.add(name);
    }
  } while (tenantScopedHelpers.size !== previousSize);
  const hasTenantScope = (body) => declaresTenantId(body) || callsTenantHelper(body);

  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  let match;

  while ((match = createTable.exec(source)) !== null) {
    // Its tenant_id was renamed to provisioned_tenant_id by the intake-scope migration.
    if (match[1] === "self_service_onboarding_requests") continue;

    if (hasTenantScope(match[0])) tenantTables.add(match[1]);
  }

  // Literal foreach lists can declare several identically scoped tables.
  const loopCreate = /foreach\s*\(\s*\[([^\]]+)\]\s+as\s+(\$\w+)\s*\)\s*\{\s*Schema::create\(\s*(\$\w+)\s*,[\s\S]*?\n\s*\}\);/g;
  for (const loop of source.matchAll(loopCreate)) {
    if (loop[2] !== loop[3] || !hasTenantScope(loop[0])) continue;
    if (!/^\s*'[a-z][a-z0-9_]*'\s*(?:,\s*'[a-z][a-z0-9_]*'\s*)*,?\s*$/.test(loop[1])) {
      throw new Error("Unsupported tenant table list in " + migration);
    }
    for (const table of loop[1].matchAll(/'([a-z][a-z0-9_]*)'/g)) {
      if (table[1] !== "self_service_onboarding_requests") tenantTables.add(table[1]);
    }
  }
  return tenantTables;
}

export async function expectedTenantTables(migrationDirectory) {
  const migrations = (await readdir(migrationDirectory))
    .filter((name) => name.endsWith(".php"))
    .sort();
  const tenantTables = new Set();
  for (const migration of migrations) {
    const source = await readFile(new URL(migration, migrationDirectory), "utf8");
    for (const table of discoverMigrationTenantTables(source, migration)) tenantTables.add(table);
  }
  if (tenantTables.size === 0) {
    throw new Error("No tenant-owned tables were discovered in the migration source.");
  }
  return [...tenantTables].sort();
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const migrationDirectory = new URL("../apps/platform/database/migrations/", import.meta.url);
  process.stdout.write((await expectedTenantTables(migrationDirectory)).join("\n") + "\n");
}
