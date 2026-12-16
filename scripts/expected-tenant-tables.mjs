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
  const tenantScopedHelpers = new Set();
  const helperPattern = /\b(?:private|protected|public)\s+function\s+([A-Za-z_]\w*)\s*\([^)]*\)[^{]*\{([\s\S]*?)(?=\n\s{4}(?:private|protected|public)\s+function|\n};)/g;

  for (const helper of source.matchAll(helperPattern)) {
    if (/(?:foreignUuid|uuid)\('tenant_id'\)/.test(helper[2])) {
      tenantScopedHelpers.add(helper[1]);
    }
  }

  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  let match;

  while ((match = createTable.exec(source)) !== null) {
    // This is a global intake record; tenant_id is only assigned after claim.
    if (match[1] === "self_service_onboarding_requests") continue;

    const declaresTenantId = /(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0]);
    const delegatesTenantScope = [...match[0].matchAll(/\$this->([A-Za-z_]\w*)\s*\(/g)]
      .some((call) => tenantScopedHelpers.has(call[1]));

    if (declaresTenantId || delegatesTenantScope) tenantTables.add(match[1]);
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

process.stdout.write([...tenantTables].sort().join("\n") + "\n");
