#!/usr/bin/env node

import { readdir, readFile } from "node:fs/promises";

const repositoryRoot = new URL("../", import.meta.url);
const migrationDirectory = new URL("apps/platform/database/migrations/", repositoryRoot);
const migrations = (await readdir(migrationDirectory))
  .filter((name) => name.endsWith(".php"))
  .sort();
const tenantTables = new Set();
const tenantColumn = /(?:foreignUuid|uuid)\('tenant_id'\)/;

for (const migration of migrations) {
  const source = await readFile(new URL(migration, migrationDirectory), "utf8");
  const scopeColumns = /private function scopeColumns\(\s*Blueprint \$table\): void\s*\{[\s\S]*?\n\s*\}/.exec(source)?.[0] ?? "";
  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  let match;

  while ((match = createTable.exec(source)) !== null) {
    // Global intake is migrated to a provisioned_tenant_id reference and
    // has its own request-scoped forced RLS policy, not tenant ownership.
    if (match[1] === "self_service_onboarding_requests") continue;
    const declaresTenant = tenantColumn.test(match[0]);
    const usesTenantScope = /\$this->scopeColumns\(\$table\)/.test(match[0])
      && tenantColumn.test(scopeColumns);

    if (declaresTenant || usesTenantScope) {
      tenantTables.add(match[1]);
    }
  }

  // Some migrations create related tenant tables from literal-name arrays
  // inside foreach loops instead of one Schema::create('name') call per table.
  const dynamicCreate = /foreach\s*\(\s*\[([\s\S]*?)\]\s+as\s+\$(\w+)\s*\)\s*\{\s*Schema::create\(\$\2,[\s\S]*?\n\s*\}\);/g;

  while ((match = dynamicCreate.exec(source)) !== null) {
    if (!tenantColumn.test(match[0])) continue;

    for (const table of match[1].matchAll(/'([a-z][a-z0-9_]*)'/g)) {
      tenantTables.add(table[1]);
    }
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
