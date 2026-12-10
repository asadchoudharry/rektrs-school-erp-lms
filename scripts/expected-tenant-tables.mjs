#!/usr/bin/env node

import { readdir, readFile } from "node:fs/promises";

const repositoryRoot = new URL("../", import.meta.url);
const migrationDirectory = new URL("apps/platform/database/migrations/", repositoryRoot);
const migrations = (await readdir(migrationDirectory))
  .filter((name) => name.endsWith(".php"))
  .sort();
const tenantTables = new Set();
const tenantColumn = /(?:foreignUuid|uuid)\('tenant_id'\)/;

function addTenantTable(name) {
  // Global intake is migrated to a provisioned_tenant_id reference and
  // has its own request-scoped forced RLS policy, not tenant ownership.
  if (name !== "self_service_onboarding_requests") tenantTables.add(name);
}

function helperMethods(source) {
  const methods = new Map();
  const pattern = /function\s+([A-Za-z_]\w*)\s*\([^)]*\)\s*:\s*void\s*\{[\s\S]*?^\s*\}/gm;
  let match;
  while ((match = pattern.exec(source)) !== null) methods.set(match[1], match[0]);
  return methods;
}

function declaresTenantId(block, methods) {
  if (tenantColumn.test(block)) return true;
  const calls = [...block.matchAll(/\$this->([A-Za-z_]\w*)\(\s*\$[A-Za-z_]\w*\s*\)/g)];
  return calls.some(([, name]) => tenantColumn.test(methods.get(name) ?? ""));
}

for (const migration of migrations) {
  const source = await readFile(new URL(migration, migrationDirectory), "utf8");
  const methods = helperMethods(source);

  const createTable = /Schema::create\('([^']+)'[\s\S]*?\n\s*\}\);/g;
  let match;
  while ((match = createTable.exec(source)) !== null) {
    if (declaresTenantId(match[0], methods)) addTenantTable(match[1]);
  }

  // Some migrations create a bounded set of tenant tables through a
  // foreach list and a variable table name (Schema::create($name, ...)).
  const dynamicCreate = /foreach\s*\(\s*\[([\s\S]*?)\]\s+as\s+\$([A-Za-z_]\w*)\s*\)\s*\{\s*Schema::create\(\s*\$\2\s*,[\s\S]*?\n\s*\}\);/g;
  while ((match = dynamicCreate.exec(source)) !== null) {
    if (!declaresTenantId(match[0], methods)) continue;
    const names = [...match[1].matchAll(/['"]([^'"]+)['"]/g)].map((item) => item[1]);
    for (const name of names) addTenantTable(name);
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
