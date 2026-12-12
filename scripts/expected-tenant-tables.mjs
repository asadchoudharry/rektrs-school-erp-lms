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

  // Include tenant tables created through shared migration table lists.
  const tenantTableList = /function\\s+tenantTables\\(\\)\\s*:\\s*array\\s*\\{\\s*return\\s*\\[([\\s\\S]*?)\\];\\s*\\}/g;
  while ((match = tenantTableList.exec(source)) !== null) {
    for (const tableName of match[1].matchAll(/['"]([a-z][a-z0-9_]*)['"]/g)) {
      tenantTables.add(tableName[1]);
    }
  }

  // Some migrations create their tables from an inline list and apply
  // forced row-level security to that same list.
  const securedTableList = /foreach\\s*\\(\\s*\\[([\\s\\S]*?)\\]\\s+as\\s+\\$[A-Za-z_]\\w*\\s*\\)\\s*\\{([\\s\\S]*?)\\n\\s*\\}/g;
  while ((match = securedTableList.exec(source)) !== null) {
    if (!/ALTER TABLE \\$[A-Za-z_]\\w* ENABLE ROW LEVEL SECURITY/.test(match[2])) continue;
    for (const tableName of match[1].matchAll(/['"]([a-z][a-z0-9_]*)['"]/g)) {
      tenantTables.add(tableName[1]);
    }
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
