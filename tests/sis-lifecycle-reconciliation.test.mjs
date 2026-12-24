import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileSisExport } from "../tools/data-reconciliation/reconcile_sis.mjs";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("complete SIS lifecycle uses one authorized, idempotent, locked state machine", async () => {
  const action = await text(
    "apps/platform/app/Domain/Sis/Actions/TransitionStudentLifecycle.php",
  );
  const policy = await text("apps/platform/app/Providers/AppServiceProvider.php");

  for (const transition of [
    "promotion",
    "transfer",
    "withdrawal",
    "graduation",
    "readmission",
  ]) {
    assert.match(action, new RegExp(`'${transition}'\\s*=>`));
  }
  for (const permission of [
    "sis.students.transfer",
    "sis.students.withdraw",
    "sis.students.graduate",
    "sis.students.readmit",
  ]) {
    assert.match(action, new RegExp(permission.replaceAll(".", "\\.")));
    assert.match(policy, new RegExp(permission.replaceAll(".", "\\.")));
  }
  assert.match(action, /DB::transaction/);
  assert.match(action, /idempotency_keys/);
  assert.match(action, /sis-student-lifecycle-request:/);
  assert.match(action, /sis-student-lifecycle:/);
  assert.match(action, /request_fingerprint/);
  assert.match(action, /expected_enrollment_version/);
  assert.match(action, /lockForUpdate/);
  assert.match(action, /StudentLifecycleEvent::query\(\)->create/);
  assert.match(action, /AuditEvent::query\(\)->create/);
  assert.match(action, /StudentLifecycleOperationReceipt::query\(\)->create/);
});

test("active-enrollment uniqueness becomes historical-state safe", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_000000_complete_sis_lifecycle_and_reconciliation.php",
  );

  assert.match(migration, /dropUnique\(\['tenant_id', 'academic_session_id', 'student_id'\]\)/);
  assert.match(migration, /enrollments_one_active_student_session/);
  assert.match(migration, /WHERE status = 'active' AND ended_on IS NULL/);
  assert.match(migration, /enrollments_one_active_roll_number/);
});

test("migration rehearsal storage is tenant isolated and review-first", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_000000_complete_sis_lifecycle_and_reconciliation.php",
  );
  const action = await text(
    "apps/platform/app/Domain/Sis/Actions/RecordSisMigrationRehearsal.php",
  );

  for (const table of [
    "sis_migration_batches",
    "sis_reconciliation_checks",
    "sis_migration_review_items",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
  assert.match(action, /Only a sanitized rehearsal report may be recorded/);
  assert.match(action, /source_fingerprint/);
  assert.match(action, /resolution_status'\s*=>\s*'open'/);
  assert.match(action, /sis\.migration\.rehearsal\.recorded/);
});

test("routes and OpenAPI expose every remaining Phase 3 transition", async () => {
  const routes = await text("apps/platform/routes/api.php");
  const contract = await text("packages/api-contracts/openapi.yaml");

  for (const operation of [
    ["transfers", "transferStudent"],
    ["withdrawals", "withdrawStudent"],
    ["graduations", "graduateStudent"],
    ["readmissions", "readmitStudent"],
    ["migration-rehearsals", "recordSisMigrationRehearsal"],
  ]) {
    assert.match(routes, new RegExp(operation[0]));
    assert.match(contract, new RegExp(`operationId: ${operation[1]}`));
  }
});

test("sanitized sample reconciliation deterministically blocks duplicates and orphans", async () => {
  const fixture = JSON.parse(
    await text(
      "tools/data-reconciliation/fixtures/smart-school-sanitized-sample.json",
    ),
  );
  const report = reconcileSisExport(fixture);

  assert.equal(report.summary.checks_total, 11);
  assert.equal(report.summary.checks_passed, 8);
  assert.equal(report.summary.checks_blocked, 3);
  assert.equal(report.summary.review_items, 3);
  assert.equal(report.summary.ready_for_import, false);
  assert.equal(report.contains_direct_identifiers, false);
  assert.match(report.source_fingerprint, /^[a-f0-9]{64}$/);
  assert.deepEqual(
    report.review_items.map((item) => item.issue_type),
    [
      "duplicate_student_number",
      "orphan_enrollment_student",
      "orphan_enrollment_session",
    ],
  );
});


test("legacy IDs are table-scoped and Smart School class-section joins are explicit", () => {
  const report = reconcileSisExport({
    sessions: [{ id: "1", code: "2026-27" }],
    classes: [{ id: "1", code: "G06" }],
    sections: [{ id: "1", code: "A" }],
    class_sections: [
      { id: "1", class_id: "1", section_id: "1" },
    ],
    students: [
      { id: "1", student_number: "SAN-001" },
    ],
    student_sessions: [
      {
        id: "1",
        student_id: "1",
        session_id: "1",
        class_id: "1",
        section_id: "1",
        status: "active",
      },
    ],
  });

  assert.equal(report.summary.ready_for_import, true);
  assert.equal(
    report.checks.find((item) => item.name === "Unique legacy row IDs per source table")?.status,
    "passed",
  );
  assert.equal(
    report.checks.find((item) => item.name === "Enrollment class-section references")?.status,
    "passed",
  );
});

test("reconciliation rejects direct identifier fields before producing a report", () => {
  assert.throws(
    () =>
      reconcileSisExport({
        sessions: [],
        classes: [],
        sections: [],
        class_sections: [],
        students: [{ id: "student-1", email: "blocked@example.test" }],
        student_sessions: [],
      }),
    /Direct identifier fields are forbidden/,
  );
});

test("TypeScript and Dart clients cover matching lifecycle contracts", async () => {
  const typescript = await text(
    "packages/api-contracts/generated/typescript/sis-client.ts",
  );
  const dart = await text("apps/mobile/lib/api/generated/sis_api.dart");

  for (const operation of [
    "enrollStudent",
    "promoteStudent",
    "transferStudent",
    "withdrawStudent",
    "graduateStudent",
    "readmitStudent",
    "recordMigrationRehearsal",
  ]) {
    assert.match(typescript, new RegExp(operation));
    assert.match(dart, new RegExp(operation));
  }
  assert.match(typescript, /Idempotency keys must contain between 16 and 180 characters/);
  assert.match(typescript, /expected_enrollment_version: number/);
  assert.match(dart, /Must contain between 16 and 180 characters/);
  assert.match(dart, /class PromoteStudentInput/);
  assert.match(dart, /expectedEnrollmentVersion/);
});

test("product UI exposes lifecycle controls and deterministic rehearsal evidence", async () => {
  const workspace = await text("app/sis-workspace.tsx");
  const delivery = await text("app/delivery-data.ts");

  assert.match(workspace, /Lifecycle controls/);
  assert.match(workspace, /Execute \{selectedAction\.label\.toLowerCase\(\)\}/);
  assert.match(workspace, /runtime\.client\.promoteStudent/);
  assert.match(workspace, /runtime\.client\.transferStudent/);
  assert.match(workspace, /runtime\.client\.withdrawStudent/);
  assert.match(workspace, /runtime\.client\.graduateStudent/);
  assert.match(workspace, /runtime\.client\.readmitStudent/);
  assert.match(workspace, /Open annual promotion/);
  assert.match(workspace, /DETERMINISTIC SAMPLE REHEARSAL/);
  assert.match(workspace, /11 checks executed · 3 blockers routed to review/);
  assert.match(delivery, /Complete lifecycle state machine/);
  assert.match(delivery, /Typed TypeScript and Dart clients/);
  assert.match(delivery, /title: "Academic foundation & SIS"[\s\S]*status: "In progress"/);
});

test("all lifecycle requests, controller, generated clients and report are present", async () => {
  for (const file of [
    "apps/platform/app/Http/Controllers/Api/V1/Sis/StudentLifecycleController.php",
    "apps/platform/app/Http/Controllers/Api/V1/Sis/SisMigrationRehearsalController.php",
    "apps/platform/app/Http/Requests/TransferStudentRequest.php",
    "apps/platform/app/Http/Requests/CloseStudentLifecycleRequest.php",
    "apps/platform/app/Http/Requests/ReadmitStudentRequest.php",
    "apps/platform/app/Http/Requests/RecordSisMigrationRehearsalRequest.php",
    "packages/api-contracts/generated/typescript/sis-client.ts",
    "apps/mobile/lib/api/generated/sis_api.dart",
    "docs/migration/phase-3-sample-rehearsal-report.json",
  ]) {
    await access(new URL(file, root));
  }
});
