import assert from "node:assert/strict";
import { readdir, readFile } from "node:fs/promises";
import test from "node:test";

const migrationDirectory = new URL("../apps/platform/database/migrations/", import.meta.url);

test("global migration files avoid PHP 8.4 ineffective imports and unsupported Blueprint checks", async () => {
  const migrationNames = (await readdir(migrationDirectory))
    .filter((name) => name.endsWith(".php"))
    .sort();

  assert.ok(migrationNames.length > 0, "expected Laravel migrations");

  for (const migrationName of migrationNames) {
    const source = await readFile(new URL(migrationName, migrationDirectory), "utf8");
    assert.doesNotMatch(
      source,
      /^use\s+[A-Za-z_][A-Za-z0-9_]*;/m,
      `${migrationName} imports a non-compound global symbol`,
    );
    assert.equal(
      source.includes("$table->check("),
      false,
      `${migrationName} uses unsupported Blueprint::check()`,
    );
  }
});
