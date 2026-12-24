import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("SIS academic structure executor is dry-run first, governed and checkpointed", async () => {
  const [action, command, bootstrap, sessionWriter, sessionLock] = await Promise.all([
    read("apps/platform/app/Domain/Sis/Actions/ExecuteSisAcademicStructureImport.php"),
    read("apps/platform/app/Console/Commands/MigrateSisAcademicStructure.php"),
    read("apps/platform/bootstrap/app.php"),
    read("apps/platform/app/Domain/Academics/Actions/CreateAcademicSession.php"),
    read("apps/platform/app/Domain/Academics/Support/CurrentAcademicSessionLock.php"),
  ]);

  assert.match(action, /platform\.imports\.execute/);
  assert.match(action, /GovernedImportOperations/);
  assert.match(action, /recordChunk/);
  assert.match(action, /ordinal' => 1/);
  assert.match(action, /legacy_record_links/);
  assert.match(action, /created_by_migration/);
  assert.match(action, /pg_advisory_xact_lock/);
  assert.match(action, /source_fingerprint.*source_sha256/s);
  assert.match(action, /source_checksum.*projection_checksum/s);
  assert.match(action, /mapping_checksum/);
  assert.match(action, /approval_evidence_checksum.*plan_checksum/s);
  assert.match(action, /checkpointReceipt/);
  assert.match(action, /CurrentAcademicSessionLock/);
  assert.match(action, /currentSessionLock->acquire/);
  assert.match(action, /assertUnlinkedDependentCreate/);
  assert.match(action, /target tenant\/institution\/campus hierarchy is invalid/);
  assert.match(action, /does not match the active tenant\/institution\/campus/);
  assert.match(action, /will not silently replace it/);

  assert.match(command, /sis:migrate-academic-structure/);
  assert.match(command, /--execute/);
  assert.match(command, /--expected-plan-checksum/);
  assert.match(command, /Dry-run only/);
  assert.match(command, /PostgresTenantScope/);
  assert.match(command, /target tenant\/institution\/campus hierarchy is invalid/);
  assert.match(bootstrap, /MigrateSisAcademicStructure::class/);

  assert.match(sessionWriter, /CurrentAcademicSessionLock/);
  assert.match(sessionWriter, /currentSessionLock->acquire/);
  assert.match(sessionLock, /academic-current-session:/);
  assert.match(sessionLock, /pg_advisory_xact_lock/);
});
