import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import ts from "typescript";

const source = await readFile(new URL("../packages/api-contracts/generated/typescript/academic-operations-client.ts", import.meta.url), "utf8");
const { outputText } = ts.transpileModule(source, {
  compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext },
});
const { AcademicOperationsApiClient } = await import("data:text/javascript;base64," + Buffer.from(outputText).toString("base64"));
const context = { accessToken: "test-token", tenantId: "tenant", institutionId: "institution", campusId: "campus", academicSessionId: "session" };
const id = "00000000-0000-4000-8000-000000000001";
const path = "/api/v1/academics/subject-offerings/" + id;

test("offering PATCH uses the authenticated shared context and exact payload", async () => {
  const body = { credits: 3, status: "inactive" };
  const receipt = { data: { id, attributes: body } };
  const client = new AcademicOperationsApiClient("https://school.example", context, async (url, init) => {
    assert.equal(url, "https://school.example" + path);
    assert.equal(init.method, "PATCH");
    assert.equal(init.headers.Authorization, "Bearer test-token");
    assert.equal(init.headers["X-Tenant-ID"], "tenant");
    assert.equal(init.headers["X-Institution-ID"], "institution");
    assert.equal(init.headers["X-Campus-ID"], "campus");
    assert.equal(init.headers["X-Academic-Session-ID"], "session");
    assert.deepEqual(JSON.parse(init.body), body);
    return Response.json(receipt);
  });
  assert.deepEqual(await client.updateSubjectOffering(id, body), receipt);
});

test("offering DELETE sends no body and returns the server deletion receipt", async () => {
  const receipt = { data: { type: "subject_offering_deletions", id } };
  const client = new AcademicOperationsApiClient("https://school.example", context, async (url, init) => {
    assert.equal(url, "https://school.example" + path);
    assert.equal(init.method, "DELETE");
    assert.equal(init.headers["X-Academic-Session-ID"], "session");
    assert.equal(init.body, undefined);
    return Response.json(receipt);
  });
  assert.deepEqual(await client.deleteSubjectOffering(id), receipt);
});

test("offering DELETE propagates governed 422 without claiming success", async () => {
  const client = new AcademicOperationsApiClient("https://school.example", context, async () =>
    Response.json({ errors: { subject_offering_id: ["Offering is in use."] } }, { status: 422 })
  );
  await assert.rejects(client.deleteSubjectOffering(id), /422/);
});
