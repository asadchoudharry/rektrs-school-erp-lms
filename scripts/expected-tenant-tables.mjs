#!/usr/bin/env node
// Target branch: chatgpt/dokploy-vps-vercel-cleanup-20261211
// Tenant table manifest delegates to the tested source inventory parser.

import { readdir, readFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";
import { tenantTablesIn } from "./tenant-table-inventory.mjs";

export { tenantTablesIn as discoverTenantTables };

const repositoryRoot = new URL("../", import.meta.url);
const migrationDirectory = new URL("apps/platform/database/migrations/", repositoryRoot);
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const migrations = (await readdir(migrationDirectory))
    .filter((name) => name.endsWith(".php"))
    .sort();
  const tenantTables = new Set();

  for (const migration of migrations) {
    const source = await readFile(new URL(migration, migrationDirectory), "utf8");
    for (const table of tenantTablesIn(source, migration)) tenantTables.add(table);
  }

  if (tenantTables.size === 0) {
    throw new Error("No tenant-owned tables were discovered in the migration source.");
  }

  process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
}
