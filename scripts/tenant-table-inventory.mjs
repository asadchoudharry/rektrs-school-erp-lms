// Source-derived manifest; no PHP is evaluated.
// Only resolve statically declared table names and Blueprint helpers. An
// unfamiliar create form must fail the evidence gate rather than omit tables.
function hasTenantColumn(body, blueprint, source, migration, seen = new Set()) {
  const column = new RegExp(String.raw`\$${blueprint}\s*->(?:foreignUuid|uuid)\s*\(\s*['"]tenant_id['"]\s*\)`);
  if (column.test(body)) return true;

  const helperCalls = new RegExp(String.raw`\$this\s*->\s*(\w+)\s*\(\s*\$${blueprint}\b`, "g");
  for (const [, method] of body.matchAll(helperCalls)) {
    if (seen.has(method)) {
      throw new Error(`${migration}: recursive Blueprint helper ${method}`);
    }
    const definition = new RegExp(
      String.raw`^([ \t]*)(?:(?:private|protected|public)\s+)?function\s+${method}\(\s*Blueprint\s+\$(\w+)[^)]*\)\s*:\s*void\s*\{([\s\S]*?)^\1\}`,
      "m",
    ).exec(source);
    if (!definition) {
      throw new Error(`${migration}: unresolved Blueprint helper ${method}`);
    }
    if (hasTenantColumn(definition[3], definition[2], source, migration, new Set([...seen, method]))) {
      return true;
    }
  }
  return false;
}

function loopTableNames(source, index, variable, migration) {
  // These migrations iterate over a literal list immediately before create.
  // Do not guess table names from arbitrary expressions or policy SQL.
  const loop = /foreach\s*\(\s*\[\s*((?:['"][a-z_][a-z0-9_]*['"]\s*,\s*)*['"][a-z_][a-z0-9_]*['"]\s*,?)\s*\]\s+as\s+\$(\w+)\s*\)\s*\{\s*$/.exec(
    source.slice(0, index),
  );
  if (!loop || loop[2] !== variable) {
    throw new Error(`${migration}: unresolved Schema::create table variable $${variable}`);
  }
  return [...loop[1].matchAll(/['"]([a-z_][a-z0-9_]*)['"]/g)].map((match) => match[1]);
}

export function tenantTablesIn(source, migration = "migration") {
  const tenantTables = new Set();
  const createTable = /^([ \t]*)Schema::create\s*\(\s*(?:['"]([a-z_][a-z0-9_]*)['"]|\$(\w+))\s*,\s*(?:static\s+)?function\s*\(\s*Blueprint\s+\$(\w+)\s*\)[^{]*\{([\s\S]*?)^\1\}\);/gm;
  const creates = [...source.matchAll(createTable)];
  if (creates.length !== [...source.matchAll(/Schema::create\s*\(/g)].length) {
    throw new Error(`${migration}: unsupported Schema::create declaration`);
  }

  for (const match of creates) {
    const [, , literal, variable, blueprint, body] = match;
    const names = literal ? [literal] : loopTableNames(source, match.index, variable, migration);
    if (!hasTenantColumn(body, blueprint, source, migration)) continue;
    for (const name of names) {
      // Global intake is migrated to a provisioned_tenant_id reference and
      // has its own request-scoped forced RLS policy, not tenant ownership.
      if (name !== "self_service_onboarding_requests") tenantTables.add(name);
    }
  }
  return [...tenantTables].sort();
}
