import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const shell = await readFile(new URL("../app/platform-shell.tsx", import.meta.url), "utf8");
const workspace = await readFile(new URL("../app/delivery-workspace.tsx", import.meta.url), "utf8");
const data = await readFile(new URL("../app/delivery-data.ts", import.meta.url), "utf8");
const acceptanceSurfaces = await Promise.all([
  "../app/analytics-ai-workspace.tsx",
  "../app/operations-workspace.tsx",
  "../app/mobile-workspace.tsx",
  "../docs/PHASE_4_ACCEPTANCE.md",
  "../docs/PHASE_5_ACCEPTANCE.md",
  "../docs/PHASE_6_ACCEPTANCE.md",
  "../docs/PHASE_7_ACCEPTANCE.md",
  "../docs/PHASE_8_ACCEPTANCE.md",
  "../docs/PHASE_STATUS.md",
  "../docs/ROADMAP.md",
  "../docs/RUNTIME_BASELINE_ACCEPTANCE.md",
  "../docs/STATUS.md",
].map((path) => readFile(new URL(path, import.meta.url), "utf8")));
const metrics = JSON.parse(
  await readFile(new URL("../docs/audit/source-audit-metrics.json", import.meta.url), "utf8"),
);

test("delivery center is reachable from the main product navigation", () => {
  assert.match(shell, />Delivery center</);
  assert.match(shell, /<DeliveryWorkspace/);
});

test("phase tracker shows every implementation phase from zero through ten", () => {
  const phases = [...data.matchAll(/^\s+id: "(\d+)",$/gm)].map((match) => match[1]);
  assert.deepEqual(phases, ["0", "1", "2", "3", "4", "5", "6", "7", "8", "9", "10"]);
  assert.match(workspace, /Source complete/);
  assert.match(workspace, /Pending runtime/);
  assert.match(workspace, /Evidence-based status/);
});

test("production posture is fail-closed and never inferred from source percentages", () => {
  assert.match(workspace, /NO-GO · 7 gate groups open/);
  assert.match(workspace, /Acceptance state is evidence-driven/);
  assert.doesNotMatch(workspace, /75% evidenced|25% remaining/);
  assert.doesNotMatch(data, /\bprogress:\s*\d+/);
  assert.doesNotMatch(acceptanceSurfaces.join("\n"), /evidence-weighted|in progress at \d+%|source complete at 100%/i);
});

test("visible source metrics match the reproducible audit output", () => {
  assert.equal(metrics.smartSchool.version, "7.2.0");
  assert.equal(metrics.smartSchool.tables, 196);
  assert.equal(metrics.smartSchool.publicActions, 1796);
  assert.equal(metrics.smartSchool.permissionCategories, 244);
  assert.equal(metrics.waveor.version, "3.0.6");
  assert.equal(metrics.waveor.mappedCapabilities, 13);
  assert.equal(metrics.combinedInferredRoutes, 2848);
  for (const value of ["196", "1,796", "244", "2,848"]) {
    assert.match(data, new RegExp(value.replace(",", ",")));
  }
});

test("Waveor adaptation explicitly avoids framework downgrade and unsafe impersonation", () => {
  assert.match(data, /Replace with tenant-approved, time-boxed support session/);
  assert.match(workspace, /without importing its Laravel 12\/Filament 4 stack/);
});
