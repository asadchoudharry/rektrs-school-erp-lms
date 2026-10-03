import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = (path) => readFile(new URL(`../${path}`, import.meta.url), "utf8");

test("the PII operator entry point is private, dry-run first and separately approval-bound", async () => {
  const [action, command, bootstrap, feature] = await Promise.all([
    read("apps/platform/app/Domain/Sis/Actions/ExecuteSisPiiImport.php"),
    read("apps/platform/app/Console/Commands/MigrateSisPii.php"),
    read("apps/platform/bootstrap/app.php"),
    read("apps/platform/tests/Feature/SisPiiImportIntegrityTest.php"),
  ]);
  assert.match(bootstrap, /MigrateSisPii::class/);
  assert.match(command, /--expected-plan-checksum/);
  assert.match(command, /--expected-bundle-checksum/);
  assert.match(command, /fileperms/);
  assert.match(command, /no rows were written/);
  assert.doesNotMatch(command, /report\(\$exception\)|getMessage\(\)/);
  assert.match(action, /approval_evidence_checksum.*bundle_checksum/);
  assert.match(action, /Crypt::encryptString/);
  assert.match(action, /Crypt::decryptString/);
  assert.match(action, /array_chunk/);
  assert.match(action, /recordChunk/);
  assert.match(action, /created_by_migration/);
  assert.match(feature, /rolls back every PII row/);
  assert.match(feature, /invisible to another tenant/);
});
