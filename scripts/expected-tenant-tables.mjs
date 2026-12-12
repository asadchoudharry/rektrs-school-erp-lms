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
  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  let match;

  while ((match = createTable.exec(source)) !== null) {
    // Global intake is migrated to a provisioned_tenant_id reference and
    // has its own request-scoped forced RLS policy, not tenant ownership.
    if (match[1] === "self_service_onboarding_requests") continue;
    if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0])) {
      tenantTables.add(match[1]);
    }
  }

  // Some tenant-owned tables are created by an upstream/vendor migration and
  // receive tenant_id in a later Schema::table alteration. Include those too
  // so the source manifest matches the runtime information_schema inventory.
  const alterTable = /Schema::table\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  while ((match = alterTable.exec(source)) !== null) {
    if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0])) {
      tenantTables.add(match[1]);
    }
  }

  // Migrations that create tenant tables from explicit RLS table lists use
  // tenantTables() instead of declaring every table in this migration.
  const tenantTableList = /function tenantTables\(\): array\s*\{\s*return\s*\[([\s\S]*?)\];/g;
  while ((match = tenantTableList.exec(source)) !== null) {
    const listedTable = /'([a-z][a-z0-9_]*)'/g;
    let listedMatch;
    while ((listedMatch = listedTable.exec(match[1])) !== null) {
      tenantTables.add(listedMatch[1]);
    }
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
