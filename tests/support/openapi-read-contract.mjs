import assert from "node:assert/strict";

// Check the exact path, GET method and globally unique operation ID instead
// of pinning unrelated aggregate counts that grow as new modules are added.
export function assertOpenApiRead(openapi, path, expectedOperationId) {
  const paths = [...openapi.matchAll(/^  (\/[^\n]+):\r?$/gm)];
  const indexes = paths.flatMap((entry, index) => entry[1] === path ? [index] : []);
  assert.equal(indexes.length, 1, `expected one OpenAPI path: ${path}`);
  const index = indexes[0];
  const start = paths[index].index;
  const components = openapi.indexOf("\ncomponents:", start);
  const end = paths[index + 1]?.index ?? (components === -1 ? openapi.length : components);
  const block = openapi.slice(start, end);
  const fields = [...block.matchAll(/^    ([A-Za-z][\w-]*):(?:[^\n]*)$/gm)];
  const getIndexes = fields.flatMap((entry, i) => entry[1] === "get" ? [i] : []);
  assert.equal(getIndexes.length, 1, `expected one GET for ${path}`);
  const i = getIndexes[0];
  const getBlock = block.slice(fields[i].index, fields[i + 1]?.index ?? block.length);
  const ids = [...getBlock.matchAll(/^      operationId:\s*([A-Za-z][\w-]*)\s*$/gm)];
  assert.equal(ids.length, 1, `expected one GET operation ID for ${path}`);
  const id = ids[0][1];
  if (expectedOperationId !== undefined) assert.equal(id, expectedOperationId, path);
  const allIds = [...openapi.matchAll(/^      operationId:\s*([A-Za-z][\w-]*)\s*$/gm)];
  assert.equal(allIds.filter((entry) => entry[1] === id).length, 1, `duplicate operation ID: ${id}`);
}
