import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import test from "node:test";

const manifest = fileURLToPath(new URL("../scripts/expected-tenant-tables.mjs", import.meta.url));

test("cafeteria tables using scopeColumns are included in the tenant table manifest", () => {
  const tables = new Set(execFileSync("node", [manifest], { encoding: "utf8" }).trim().split("\n"));

  for (const table of ["cafeteria_menus", "cafeteria_menu_items", "cafeteria_meal_plans"]) {
    assert.ok(tables.has(table), table + " is missing from the tenant table manifest");
  }
});
