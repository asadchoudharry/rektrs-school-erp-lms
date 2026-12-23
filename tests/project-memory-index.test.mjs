import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { spawnSync } from "node:child_process";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("project memory stays compact, machine readable and honest", async () => {
  const registry = JSON.parse(await read("docs/project-memory.json"));
  assert.deepEqual(registry.truth_model.layers, [
    "database", "write_api", "read_api", "connected_ui", "runtime_qa", "approved_data",
  ]);
  assert.equal(registry.truth_model.operational_modules_accepted, 0);
  assert.equal(registry.project.production_posture, "NO-GO");
  assert.deepEqual(
    registry.modules.filter((item) => item.active).map((item) => item.id),
    ["migration_release", "cafeteria"],
  );
  for (const item of registry.modules) {
    assert.ok(item.id);
    assert.ok(item.next);
    assert.ok(Array.isArray(item.paths) && item.paths.length > 0);
    for (const layer of registry.truth_model.layers) assert.ok(item.layers[layer]);
  }
});

test("project guidance routes future work through the compact registry", async () => {
  const agents = await read("AGENTS.md");
  assert.match(agents, /docs\/project-memory\.json/);
  assert.match(agents, /scripts\/project-context\.mjs/);
  assert.match(agents, /all six layers are accepted/);

  const result = spawnSync(process.execPath, ["scripts/project-context.mjs", "--module", "academics"], {
    cwd: new URL("..", import.meta.url),
    encoding: "utf8",
  });
  assert.equal(result.status, 0, result.stderr);
  const context = JSON.parse(result.stdout);
  assert.equal(context.module.id, "academics");
  assert.equal(context.module.layers.read_api, "source_complete_vertical");
  assert.ok(result.stdout.length < 12000, "module brief must stay compact enough to avoid full-history replay");
});
