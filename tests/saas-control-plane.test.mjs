import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const shell = await readFile(new URL("../app/platform-shell.tsx", import.meta.url), "utf8");
const workspace = await readFile(new URL("../app/saas-admin-workspace.tsx", import.meta.url), "utf8");
const data = await readFile(new URL("../app/saas-control-data.ts", import.meta.url), "utf8");

test("platform owner opens in the dedicated SaaS administration workspace", () => {
  assert.match(shell, /useState\("saas-admin"\)/);
  assert.match(shell, /useState\("Platform Owner"\)/);
  assert.match(shell, /<SaasAdminWorkspace/);
  assert.match(shell, />SaaS Admin</);
});

test("SaaS control plane covers the six required owner workspaces", () => {
  for (const label of [
    "Command center",
    "Institutions",
    "Plans & billing",
    "Feature control",
    "Platform operations",
    "Security & audit",
  ]) {
    assert.match(workspace, new RegExp(label.replace("&", "\\&")));
  }
});

test("control data includes tenants, plans, entitlements, operations and immutable audit evidence", () => {
  assert.equal([...data.matchAll(/id: "TEN-\d+"/g)].length, 6);
  assert.equal([...data.matchAll(/name: "(?:Launch|Growth|Scale|Enterprise)"/g)].length, 4);
  assert.equal([...data.matchAll(/\{ id: "[^"]+", feature:/g)].length, 10);
  assert.equal([...data.matchAll(/\{ name: "[^"]+", region: "[^"]+", status:/g)].length, 5);
  assert.equal([...data.matchAll(/\{ actor: /g)].length, 6);
});

test("privileged tenant actions are staged behind approval and audit guardrails", () => {
  assert.match(workspace, /tenant approval and MFA are required/i);
  assert.match(workspace, /platform finance approval is required/i);
  assert.match(workspace, /immutable audit evidence/i);
  assert.match(workspace, /Action staged safely/);
});
