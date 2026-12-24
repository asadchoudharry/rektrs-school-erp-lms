import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

test("frontend production image runs the Vinext standalone Node bundle", async () => {
  const [nextConfig, dockerfile] = await Promise.all([
    readFile(new URL("next.config.ts", root), "utf8"),
    readFile(new URL("docker/frontend/Dockerfile", root), "utf8"),
  ]);

  assert.match(nextConfig, /output:\s*["']standalone["']/);
  assert.match(dockerfile, /\/app\/dist\/standalone\s+\.\//);
  assert.match(dockerfile, /HOST=0\.0\.0\.0/);
  assert.match(dockerfile, /CMD \["node", "server\.js"\]/);
  assert.doesNotMatch(dockerfile, /vinext",\s*"start"/);
});
