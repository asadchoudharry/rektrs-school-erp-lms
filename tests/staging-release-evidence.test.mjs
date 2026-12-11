import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = (path) => readFile(new URL(path, import.meta.url), "utf8");
const [writer, workflow, dockerfile, buildScript, memory, installDokploy, deployment] = await Promise.all([
  read("../scripts/write-release-marker.mjs"),
  read("../.github/workflows/staging-live-smoke.yml"),
  read("../docker/frontend/Dockerfile"),
  read("../scripts/build-verified.sh"),
  read("../docs/project-memory.json"),
  read("../INSTALL-DOKPLOY.md"),
  read("../docs/DEPLOYMENT.md"),
]);

test("release marker is derived only from project truth and fails on checkpoint drift", () => {
  assert.match(writer, /docs\/project-memory\.json/);
  assert.match(writer, /public\/\.well-known\/rektrs-release\.json/);
  assert.match(writer, /sourceCheckpoint !== checkpoint/);
  assert.match(writer, /deploymentBranch !== "staging"/);
  assert.doesNotMatch(writer, /Date\(|new Date|Math\.random|crypto\.random/i);
});

test("root and Dokploy frontend builds both generate the release marker before build", () => {
  assert.match(buildScript, /node.*write-release-marker\.mjs/);
  assert.match(buildScript, /vinext.*build/s);
  assert.match(dockerfile, /RUN node scripts\/write-release-marker\.mjs[\s\S]*RUN \.\/node_modules\/\.bin\/vinext build/);
});

test("staging smoke waits for the current checkpoint and preserves evidence", () => {
  assert.match(workflow, /branches: \[staging\]/);
  assert.match(workflow, /expected-release\.json/);
  assert.match(workflow, /live-release\.json/);
  assert.match(workflow, /cmp -s expected-release\.json live-release\.json/);
  assert.match(workflow, /deploy\/dokploy\/healthcheck\.sh/);
  assert.match(workflow, /retention-days: 90/);
  assert.match(workflow, /STAGING-SMOKE-SHA256SUMS/);
});

test("project truth and deployment docs distinguish live smoke from production acceptance", () => {
  assert.match(memory, /"latest_verified_checkpoint": 72/);
  assert.match(memory, /"source_checkpoint": 72/);
  assert.match(memory, /"live_smoke"/);
  assert.match(installDokploy, /rektrs-release\.json/);
  assert.match(deployment, /Staging live evidence/);
  assert.ok(deployment.replace(/\s+/g, " ").includes("does not prove approved data, provider/device conformance, authenticated role UAT or production readiness"));
});


