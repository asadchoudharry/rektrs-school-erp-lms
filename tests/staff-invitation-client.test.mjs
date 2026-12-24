import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import ts from "typescript";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");
const source = await read("packages/api-contracts/generated/typescript/identity-access-client.ts");
const { outputText } = ts.transpileModule(source, {
  compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext },
});
const { StaffInvitationRegistrationClient } = await import(
  "data:text/javascript;base64," + Buffer.from(outputText).toString("base64")
);
const base = "https://school.example.test";
const path = "/api/v1/auth/staff-invitations/accept-existing";
const input = {
  tenant_id: "tenant-placeholder",
  invitation_id: "invitation-placeholder",
  invitation_token: "token-placeholder",
  email: "staff@example.test",
  password: "password",
  email_proof: "proof-placeholder",
};

test("existing staff acceptance sends only governed fields without tenant credentials", async () => {
  const receipt = { data: { id: "membership-placeholder", status: "pending_mfa" } };
  const client = new StaffInvitationRegistrationClient(base, async (url, init) => {
    assert.equal(url, base + path);
    assert.equal(init.method, "POST");
    assert.equal(init.redirect, "error");
    assert.equal(init.headers.accept, "application/json");
    assert.equal(init.headers.authorization, undefined);
    assert.equal(init.headers["x-tenant-id"], undefined);
    assert.deepEqual(JSON.parse(init.body), input);
    return Response.json(receipt, { status: 201 });
  });
  assert.deepEqual(await client.acceptExisting({ ...input, role_key: "tenant_owner", name: "ignored" }), receipt);
});

for (const status of [404, 422, 429, 503]) {
  test("existing staff acceptance propagates HTTP " + status, async () => {
    const client = new StaffInvitationRegistrationClient(base, async () =>
      Response.json({ message: "Denied" }, { status })
    );
    await assert.rejects(client.acceptExisting(input), new RegExp(String(status)));
  });
}

test("all public staff invitation routes remain in OpenAPI, Laravel and both clients", async () => {
  const openapi = await read("packages/api-contracts/openapi.yaml");
  const routes = await read("apps/platform/routes/api.php");
  const dart = await read("apps/mobile/lib/api/generated/identity_access_api.dart");
  for (const operation of ["proof", "register", "accept-existing"]) {
    const endpoint = "/api/v1/auth/staff-invitations/" + operation;
    assert.ok(openapi.includes(endpoint + ":"));
    assert.ok(routes.includes("staff-invitations/" + operation));
    assert.ok(source.includes(endpoint));
    assert.ok(dart.includes(endpoint));
  }
  assert.ok(dart.includes("request.followRedirects = false"));
});
