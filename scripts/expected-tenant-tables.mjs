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
  const tenantScopedHelpers = new Set(
    [...source.matchAll(/(?:public|protected|private)\s+function\s+(\w+)\s*\([^)]*\)\s*:\s*void\s*\{([\s\S]*?)\n    \}/g)]
      .filter(([, , body]) => /(?:foreignUuid|uuid)\('tenant_id'\)/.test(body))
      .map(([, name]) => name),
  );
  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  let match;

  while ((match = createTable.exec(source)) !== null) {
    // Global intake is migrated to a provisioned_tenant_id reference and
    // has its own request-scoped forced RLS policy, not tenant ownership.
    if (match[1] === "self_service_onboarding_requests") continue;
    const usesTenantScopedHelper = [...match[0].matchAll(/\$this->(\w+)\s*\(/g)]
      .some(([, helper]) => tenantScopedHelpers.has(helper));
    if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0]) || usesTenantScopedHelper) {
      tenantTables.add(match[1]);
    }
  }
  // Literal foreach lists can declare several identically scoped tables.
  const loopCreate = /foreach\s*\(\s*\[([^\]]+)\]\s+as\s+(\$\w+)\s*\)\s*\{\s*Schema::create\(\s*(\$\w+)\s*,[\s\S]*?\n\s*\}\);/g;
  for (const loop of source.matchAll(loopCreate)) {
    if (loop[2] !== loop[3] || !/(?:foreignUuid|uuid)\('tenant_id'\)/.test(loop[0])) continue;
    if (!/^\s*'[a-z][a-z0-9_]*'\s*(?:,\s*'[a-z][a-z0-9_]*'\s*)*,?\s*$/.test(loop[1])) {
      throw new Error("Unsupported tenant table list in " + migration);
    }
    for (const table of loop[1].matchAll(/'([a-z][a-z0-9_]*)'/g)) {
      if (table[1] !== "self_service_onboarding_requests") tenantTables.add(table[1]);
    }
  }

}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
