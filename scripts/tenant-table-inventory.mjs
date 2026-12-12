// Source-derived manifest supports literal table declarations, literal foreach
// declarations, and same-migration Blueprint helpers. No PHP is evaluated.
export function tenantTablesIn(source) {
  const tenantColumn = /(?:foreignUuid|uuid)\(\s*['"]tenant_id['"]\s*\)/;
  const helpers = new Set();
  for (const match of source.matchAll(/function\s+(\w+)\(Blueprint\s+\$\w+\)\s*:\s*void\s*\{([\s\S]*?)\n    \}/g)) {
    if (tenantColumn.test(match[2])) helpers.add(match[1]);
  }
  const ownsTenant = body => tenantColumn.test(body) ||
    [...helpers].some(helper => new RegExp('\\$this->' + helper + '\\(').test(body));
  const tables = new Set();
  for (const match of source.matchAll(/Schema::create\(\s*['"]([^'"]+)['"][\s\S]*?\n\s*\}\);/g)) {
    if (ownsTenant(match[0])) tables.add(match[1]);
  }
  const loop = /foreach\s*\(\s*(\[(?:\s*'[a-z_][a-z0-9_]*'\s*,?)*\s*\])\s+as\s+\$(\w+)\s*\)\s*\{\s*Schema::create\(\s*\$\2\s*,([\s\S]*?)\n\s*\}\);/g;
  for (const match of source.matchAll(loop)) {
    if (ownsTenant(match[3])) {
      for (const name of match[1].matchAll(/'([a-z_][a-z0-9_]*)'/g)) tables.add(name[1]);
    }
  }
  // Include existing tables that receive tenant ownership in a later migration.
  const alterTable = /Schema::table\(\s*['"]([^'"]+)['"][\s\S]*?\n\s*\}\);/g;
  for (const match of source.matchAll(alterTable)) {
    if (ownsTenant(match[0])) tables.add(match[1]);
  }
  // Include literal tenant table lists used by RLS migration helpers.
  const tenantList = /function\s+tenantTables\s*\(\s*\)\s*:\s*array\s*\{\s*return\s*\[([\s\S]*?)\];/g;
  for (const match of source.matchAll(tenantList)) {
    for (const name of match[1].matchAll(/['"]([a-z_][a-z0-9_]*)['"]/g)) {
      tables.add(name[1]);
    }
  }

  // The global signup intake uses its own request-scoped policy after migration.
  tables.delete('self_service_onboarding_requests');
  return [...tables].sort();
}
