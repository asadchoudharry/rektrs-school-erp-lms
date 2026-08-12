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
    if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0])) {
      tenantTables.add(match[1]);
    }
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
