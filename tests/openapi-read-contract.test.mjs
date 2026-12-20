import assert from "node:assert/strict";
import test from "node:test";
import { assertOpenApiRead } from "./support/openapi-read-contract.mjs";

const contract = `paths:
  /api/v1/example:
    post:
      operationId: createExample
    get:
      operationId: getExample
  /api/v1/other:
    get:
      operationId: getOther
components:
  schemas:
    Sample:
      type: object
`;

test("scoped GET contract permits independently added operations", () => {
  assert.doesNotThrow(() => assertOpenApiRead(contract, "/api/v1/example", "getExample"));
  assert.doesNotThrow(() => assertOpenApiRead(contract, "/api/v1/other"));
});

test("scoped GET contract rejects missing paths, GET methods, and wrong operation IDs", () => {
  assert.throws(() => assertOpenApiRead(contract, "/api/v1/missing"));
  assert.throws(() => assertOpenApiRead(contract.replace("    get:\n      operationId: getExample\n", ""), "/api/v1/example"));
  assert.throws(() => assertOpenApiRead(contract, "/api/v1/example", "createExample"));
});

test("scoped GET contract rejects duplicate paths and operation IDs", () => {
  assert.throws(() => assertOpenApiRead(contract.replace("/api/v1/other", "/api/v1/example"), "/api/v1/example"));
  assert.throws(() => assertOpenApiRead(contract.replace("getOther", "getExample"), "/api/v1/example"));
});
