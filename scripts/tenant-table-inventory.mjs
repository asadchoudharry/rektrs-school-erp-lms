// Source-derived manifest supports literal table declarations, bounded literal loops,
// and same-migration Blueprint helpers. No PHP is evaluated.
export function tenantTablesIn(source) {
  const tenantColumn = /(?:foreignUuid|uuid)\(\s*['"]tenant_id['"]\s*\)/;
  const helpers = new Map();
  const helperPattern = /^([ \t]+)(?:(?:public|protected|private)\s+)?function\s+(\w+)\s*\(\s*Blueprint\s+\$\w+\s*\)\s*:\s*void\s*\{\s*\n([\s\S]*?)^\1\}/gm;

  for (const match of source.matchAll(helperPattern)) {
    if (tenantColumn.test(match[3])) helpers.set(match[2], match[3]);
  }

  const usesTenantHelper = (body) => [...helpers.keys()].some((name) =>
    new RegExp('\\$this->' + name + '\\s*\\(').test(body));
  const ownsTenant = (body) => tenantColumn.test(body) || usesTenantHelper(body);
  const tables = new Set();

  const createTable = /Schema::create\(\s*['"]([^'"]+)['"][\s\S]*?\n\s*\}\);/g;
  for (const match of source.matchAll(createTable)) {
    if (ownsTenant(match[0])) tables.add(match[1]);
  }

  const loop = /foreach\s*\(\s*(\[(?:\s*['"][a-z_][a-z0-9_]*['"]\s*,?)*\s*\])\s+as\s+\$(\w+)\s*\)\s*\{\s*Schema::create\(\s*\$\2\s*,([\s\S]*?)\n\s*\}\);/g;
  for (const match of source.matchAll(loop)) {
    if (!ownsTenant(match[3])) continue;
    for (const name of match[1].matchAll(/['"]([a-z_][a-z0-9_]*)['"]/g)) tables.add(name[1]);
  }

  tables.delete("self_service_onboarding_requests");
  return [...tables].sort();
}
