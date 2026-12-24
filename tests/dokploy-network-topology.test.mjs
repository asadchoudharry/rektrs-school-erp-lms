import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

test("Dokploy compose keeps all internal services on the private school network", async () => {
  const compose = await readFile(new URL("compose.dokploy.yaml", root), "utf8");

  assert.match(
    compose,
    /x-platform-service:[\s\S]*?networks:\n\s+- school-internal[\s\S]*?services:/,
    "platform app, worker, and scheduler must inherit the private network",
  );

  for (const service of ["gateway", "frontend", "postgres", "valkey", "migrate"]) {
    const servicePattern = new RegExp(
      `\\n  ${service}:\\n[\\s\\S]*?networks:\\n\\s+- school-internal(?=\\n\\n  [a-z]|\\n\\nnetworks:)`,
    );
    assert.match(compose, servicePattern, `${service} must join school-internal`);
  }

  assert.match(
    compose,
    /\nnetworks:\n  school-internal:\n    driver: bridge\n/,
    "school-internal must be an explicit bridge network",
  );
});
