import assert from "node:assert/strict";
import { readdir, readFile } from "node:fs/promises";
import test from "node:test";

const migrationDirectory = new URL("../apps/platform/database/migrations/", import.meta.url);

test("global migration files avoid known migration compatibility hazards", async () => {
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

test("platform ledger reversal foreign key is deferred and tenant scoped", async () => {
  const source = await readFile(
    new URL("2026_07_29_040000_complete_platform_subscription_billing.php", migrationDirectory),
    "utf8",
  );

  assert.match(source, /\$table->uuid\('reversal_of_id'\)->nullable\(\);/);
  assert.doesNotMatch(
    source,
    /foreignUuid\('reversal_of_id'\).*constrained\('platform_ledger_entries'\)/,
  );
  assert.match(
    source,
    /unique\(\['tenant_id', 'id'\], 'platform_ledger_tenant_entry_unique'\)/,
  );
  assert.match(
    source,
    /foreign\(\['tenant_id', 'reversal_of_id'\], 'platform_ledger_reversal_tenant_fk'\)/,
  );
  assert.match(source, /references\(\['tenant_id', 'id'\]\)/);
});
