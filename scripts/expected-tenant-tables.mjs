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
  const tenantHelpers = new Set();

  // Discover migration-local Blueprint helpers that add tenant_id.
  const helperPattern = /function\s+([A-Za-z_]\w*)\s*\([^)]*\)\s*:\s*void\s*\{([\s\S]*?)^\s{4}\}/gm;
  for (const helper of source.matchAll(helperPattern)) {
    if (tenantColumn.test(helper[2])) tenantHelpers.add(helper[1]);
  }

  const hasTenantColumn = (block) => {
    if (tenantColumn.test(block)) return true;

    for (const helper of tenantHelpers) {
      const call = new RegExp("\\$this\\s*->\\s*" + helper + "\\s*\\(");
      if (call.test(block)) return true;
    }

    return false;
  };

  const addTenantTable = (name) => {
    // Public intake uses request scope, not tenant ownership.
    if (name !== "self_service_onboarding_requests") tenantTables.add(name);
  };

  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  for (const match of source.matchAll(createTable)) {
    if (hasTenantColumn(match[0])) addTenantTable(match[1]);
  }

  // Resolve literal foreach table names against the matching create variable.
  const loopCreate = /foreach\s*\(\s*\[([^\]]+)\]\s+as\s+(\$\w+)\s*\)\s*\{\s*Schema::create\(\s*(\$\w+)\s*,[\s\S]*?\n\s*\}\);/g;
  for (const loop of source.matchAll(loopCreate)) {
    if (loop[2] !== loop[3] || !hasTenantColumn(loop[0])) continue;

    const names = [...loop[1].matchAll(/'([a-z][a-z0-9_]*)'/g)];
    const residue = loop[1].replace(/'[a-z][a-z0-9_]*'/g, "").replace(/[\s,]/g, "");
    if (names.length === 0 || residue !== "") {
      throw new Error("Unsupported tenant table list in " + migration);
    }

    for (const name of names) addTenantTable(name[1]);
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in migration source.");
}

process.stdout.write([...tenantTables].sort().join("\n") + "\n");
