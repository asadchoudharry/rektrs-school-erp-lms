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

  // Migrations that define their RLS inventory in tenantTables() are the
  // authoritative table-name source for shared/dynamic schema declarations.
  // Include these names as well as direct Schema::create declarations.
  const tenantTableLists = /function\s+tenantTables\s*\(\s*\)\s*:\s*array\s*\{[\s\S]*?return\s*\[([\s\S]*?)\];/gi;
  while ((match = tenantTableLists.exec(source)) !== null) {
    for (const [, tableName] of match[1].matchAll(/'([a-z][a-z0-9_]*)'/g)) {
      if (tableName !== "self_service_onboarding_requests") {
        tenantTables.add(tableName);
      }
    }
  }


  // Later migrations may add tenant_id to an existing table via Schema::table.
  const alterTable = /Schema::table\\(\\s*(['"])([a-z][a-z0-9_]*)\\1\\s*,([\\s\\S]*?)\\n\\s*\\}\\);/g;
  while ((match = alterTable.exec(source)) !== null) {
    if (/(?:foreignUuid|uuid)\\(\\s*(['"])tenant_id\\1\\s*\\)/.test(match[3])) {
      tenantTables.add(match[2]);
    }
  }

  // Some migrations create a fixed, literal table set inside a foreach loop:
  // Schema::create($name, ...) hides those table names from the literal parser.
  const dynamicCreate = /foreach\s*\(\s*\[([^\]]+)\]\s+as\s+\$(\w+)\s*\)\s*\{\s*Schema::create\(\$\2,[\s\S]*?\n\s*\}\);/g;
  while ((match = dynamicCreate.exec(source)) !== null) {
    if (!/(?:foreignUuid|uuid)\('tenant_id'\)/.test(match[0])) continue;
    for (const [, tableName] of match[1].matchAll(/'([^']+)'/g)) {
      if (tableName !== "self_service_onboarding_requests") {
        tenantTables.add(tableName);
      }
    }
  }
}

const requiredSportsTables = [
  "sports",
  "teams",
  "team_memberships",
  "team_coach_assignments",
  "sporting_events",
  "practice_schedules",
  "sport_achievements",
  "sport_venues",
];
for (const sportsTable of requiredSportsTables) {
  if (!tenantTables.has(sportsTable)) {
    throw new Error(`Tenant-table manifest omitted Sports table: ${sportsTable}`);
  }
}

if (tenantTables.size === 0) {
  throw new Error("No tenant-owned tables were discovered in the migration source.");
}

process.stdout.write(`${[...tenantTables].sort().join("\n")}\n`);
