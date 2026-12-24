#!/usr/bin/env node

import { readdir, readFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const repositoryRoot = new URL("../", import.meta.url);
const migrationDirectory = new URL("apps/platform/database/migrations/", repositoryRoot);

// Only statically resolvable migration declarations are accepted. Unknown
// create shapes must fail closed rather than silently hide an RLS obligation.
export function discoverTenantTables(source, migration = "migration") {
  const tables = new Set();
  const helpers = new Map();
  const helperDeclaration = /^([ \t]*)(?:public|protected|private)\s+function\s+(\w+)\(\s*Blueprint\s+\$(\w+)(?:\s*,[^)]*)?\)\s*(?::\s*void\s*)?\{([\s\S]*?)\n\1\}/gm;
  for (const [, , name, parameter, body] of source.matchAll(helperDeclaration)) {
    helpers.set(name, { parameter, body });
  }

  function hasTenantColumn(body, parameter, visiting = new Set()) {
    const direct = new RegExp(String.raw`\$${parameter}->(?:foreignUuid|uuid)\(\s*['"]tenant_id['"]\s*\)`);
    if (direct.test(body)) return true;

    const calls = new RegExp(String.raw`\$this->(\w+)\(\s*\$${parameter}(?:\s*,|\s*\))`, "g");
    for (const [, name] of body.matchAll(calls)) {
      const helper = helpers.get(name);
      if (!helper || visiting.has(name)) {
        throw new Error("Unresolved Blueprint helper " + name + " in " + migration);
      }
      if (hasTenantColumn(helper.body, helper.parameter, new Set([...visiting, name]))) {
        return true;
      }
    }
    return false;
  }

  const createTable = /Schema::create\(\s*(?:'([a-z][a-z0-9_]*)'|\$(\w+))\s*,\s*function\s*\(\s*Blueprint\s+\$(\w+)\s*\)\s*(?:use\s*\([^)]*\)\s*)?(?::\s*void\s*)?\{([\s\S]*?)\n\s*\}\);/g;
  const declarations = [...source.matchAll(createTable)];
  if (declarations.length !== [...source.matchAll(/Schema::create\s*\(/g)].length) {
    throw new Error("Unresolved Schema::create declaration in " + migration);
  }

  for (const declaration of declarations) {
    const [, literal, variable, parameter, body] = declaration;
    let names = literal ? [literal] : [];
    if (variable) {
      const loop = source.slice(0, declaration.index).match(/foreach\s*\(\s*\[((?:\s*'[a-z][a-z0-9_]*'\s*,?)+)\s*\]\s+as\s+\$(\w+)\s*\)\s*\{\s*$/);
      if (!loop || loop[2] !== variable) {
        throw new Error("Unresolved dynamic table declaration in " + migration);
      }
      names = [...loop[1].matchAll(/'([a-z][a-z0-9_]*)'/g)].map((match) => match[1]);
    }
    if (!hasTenantColumn(body, parameter)) continue;

    for (const name of names) {
      // Global intake is migrated to a provisioned_tenant_id reference and
      // has its own request-scoped forced RLS policy, not tenant ownership.
      if (name !== "self_service_onboarding_requests") tables.add(name);
    }
  }
  return tables;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const migrations = (await readdir(migrationDirectory))
    .filter((name) => name.endsWith(".php"))
    .sort();
  const tenantTables = new Set();
  for (const migration of migrations) {
    const source = await readFile(new URL(migration, migrationDirectory), "utf8");
    for (const table of discoverTenantTables(source, migration)) tenantTables.add(table);
  }

  if (tenantTables.size === 0) {
    throw new Error("No tenant-owned tables were discovered in the migration source.");
  }
  process.stdout.write([...tenantTables].sort().join("\n") + "\n");
}
