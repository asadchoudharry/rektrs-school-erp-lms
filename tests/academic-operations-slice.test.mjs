import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileAcademicOperationsExport } from "../tools/data-reconciliation/reconcile_academic_operations.mjs";

const root = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, root), "utf8");
}

test("Phase 4 migration normalizes academic operations and forces tenant RLS", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_010000_create_academic_operations.php",
  );

  for (const table of [
    "timetable_entries",
    "timetable_conflicts",
    "timetable_substitutions",
    "attendance_registers",
    "attendance_entries",
    "attendance_corrections",
    "grade_scales",
    "exams",
    "exam_assessments",
    "assessment_results",
    "result_publications",
    "academic_report_jobs",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /ENABLE ROW LEVEL SECURITY/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id'/);
});

test("attendance submission is authorized, idempotent, enrollment-safe and source-event aware", async () => {
  const action = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/SubmitAttendanceRegister.php",
  );
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_010000_create_academic_operations.php",
  );

  assert.match(action, /authorize\('attendance\.registers\.submit'\)/);
  assert.match(action, /idempotency_keys/);
  assert.match(action, /where\('status', 'active'\)/);
  assert.match(action, /Every learner must have an active enrollment/);
  assert.match(action, /attendance\.register\.submitted/);
  assert.match(action, /DB::transaction/);
  assert.match(migration, /unique\(\['tenant_id', 'source_event_id'\]\)/);
});

test("timetable action detects section, teacher and room overlaps before scheduling", async () => {
  const action = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/CreateTimetableEntry.php",
  );

  assert.match(action, /authorize\('timetable\.entries\.manage'\)/);
  assert.match(action, /where\('starts_at', '<', \$input\['ends_at'\]\)/);
  assert.match(action, /where\('ends_at', '>', \$input\['starts_at'\]\)/);
  assert.match(action, /section_conflict/);
  assert.match(action, /teacher_conflict/);
  assert.match(action, /room_conflict/);
  assert.match(action, /timetable\.entry\.conflict_detected/);
});

test("grades use fixed-point integers and result publication enforces maker-checker", async () => {
  const calculator = await text(
    "apps/platform/app/Domain/AcademicOperations/Support/GradeCalculator.php",
  );
  const transition = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/TransitionExamResults.php",
  );
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_010000_create_academic_operations.php",
  );

  assert.match(calculator, /private const SCALE = 100/);
  assert.match(calculator, /percentage_basis_points/);
  assert.match(calculator, /intdiv\(/);
  assert.doesNotMatch(calculator, /float|double/i);
  assert.match(migration, /marks_scaled/);
  assert.match(migration, /percentage_basis_points/);
  assert.match(transition, /Maker-checker control requires a different result approver/);
  assert.match(transition, /Only approved results may be published/);
  assert.match(transition, /Incomplete or draft results block this transition/);
});

test("Phase 4 routes, OpenAPI and typed clients expose matching operations", async () => {
  const routes = await text("apps/platform/routes/api.php");
  const openapi = await text("packages/api-contracts/openapi.yaml");
  const typescript = await text(
    "packages/api-contracts/generated/typescript/academic-operations-client.ts",
  );
  const dart = await text(
    "apps/mobile/lib/api/generated/academic_operations_api.dart",
  );

  for (const operation of [
    "createTimetableEntry",
    "submitAttendanceRegister",
    "submitStaffAttendanceRegister",
    "requestAttendanceCorrection",
    "decideAttendanceCorrection",
    "requestTimetableSubstitution",
    "decideTimetableSubstitution",
    "createExamSetup",
    "recordAssessmentExtensionEvidence",
    "recordAssessmentMarks",
    "lockExamResults",
    "approveExamResults",
    "publishExamResults",
    "queueAcademicReport",
    "acknowledgeResultPublication",
  ]) {
    assert.match(openapi, new RegExp(`operationId: ${operation}`));
    assert.match(typescript, new RegExp(operation));
    assert.match(dart, new RegExp(operation));
  }
  assert.match(routes, /academic-operations\/attendance-registers/);
  assert.match(routes, /academic-operations\/report-jobs/);
  assert.match(typescript, /Idempotency keys must contain at least 16 characters/);
  assert.match(dart, /Must contain at least 16 characters/);
});

test("academic report exports require purpose, audit evidence and short-lived artifacts", async () => {
  const action = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/QueueAcademicReport.php",
  );
  const request = await text(
    "apps/platform/app/Http/Requests/QueueAcademicReportRequest.php",
  );

  assert.match(action, /authorize\('academic_reports\.export'\)/);
  assert.match(action, /An export purpose is required/);
  assert.match(action, /now\(\)->addHours\(24\)/);
  assert.match(action, /academic_report\.queued/);
  assert.match(request, /report_card/);
  assert.match(request, /transcript/);
});

test("Phase 4 completion migration adds governed staff, extension, receipt and worker evidence", async () => {
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_020000_complete_academic_operations_governance.php",
  );

  for (const table of [
    "staff_attendance_registers",
    "staff_attendance_entries",
    "staff_attendance_corrections",
    "assessment_extensions",
    "online_assessment_attempts",
    "cbse_observations",
    "result_acknowledgements",
    "academic_operations_migration_batches",
    "academic_operations_migration_reviews",
    "academic_operation_outbox",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
  }
  assert.match(migration, /artifact_checksum/);
  assert.match(migration, /artifact_mime/);
  assert.match(migration, /artifact_size_bytes/);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
});

test("learner correction flow preserves maker-checker and recalculates register totals", async () => {
  const request = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/RequestAttendanceCorrection.php",
  );
  const decision = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/DecideAttendanceCorrection.php",
  );

  assert.match(request, /authorize\('attendance\.corrections\.request'\)/);
  assert.match(request, /A pending correction already exists/);
  assert.match(request, /attendance\.correction\.requested/);
  assert.match(decision, /Maker-checker control requires a different correction approver/);
  assert.match(decision, /recalculateRegister/);
  assert.match(decision, /count\(\*\) filter/);
  assert.match(decision, /maker_checker_enforced/);
});

test("staff attendance is idempotent, membership-safe and device-event aware", async () => {
  const action = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/SubmitStaffAttendanceRegister.php",
  );
  const migration = await text(
    "apps/platform/database/migrations/2026_07_28_020000_complete_academic_operations_governance.php",
  );

  assert.match(action, /authorize\('staff_attendance\.registers\.submit'\)/);
  assert.match(action, /idempotency_keys/);
  assert.match(action, /Every staff member must have an active tenant membership/);
  assert.match(action, /staff_attendance\.register\.submitted/);
  assert.match(migration, /unique\(\['tenant_id', 'source_event_id'\]\)/);
});

test("substitution governance checks availability, workload, maker-checker and notifications", async () => {
  const request = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/RequestTimetableSubstitution.php",
  );
  const decision = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/DecideTimetableSubstitution.php",
  );

  assert.match(request, /replacement teacher is not available/i);
  assert.match(request, /daily workload limit/);
  assert.match(request, /availability_snapshot/);
  assert.match(decision, /Maker-checker control requires a different substitution approver/);
  assert.match(decision, /academic_operation_outbox/);
  assert.match(decision, /notification_outbox_recorded/);
});

test("exam setup and extension adapters keep fixed-point and provider evidence separate", async () => {
  const setup = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/CreateExamSetup.php",
  );
  const extension = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/RecordAssessmentExtensionEvidence.php",
  );

  assert.match(setup, /scaleMarks/);
  assert.match(setup, /maximum_marks_scaled/);
  assert.match(setup, /AssessmentExtension::query\(\)->create/);
  assert.match(setup, /exam\.setup\.created/);
  assert.match(extension, /cbse_observations/);
  assert.match(extension, /online_assessment_attempts/);
  assert.match(extension, /submission_hash/);
  assert.match(extension, /proctor_evidence_hash/);
});

test("result receipts and report workers are auditable, checksummed and expiring", async () => {
  const receipt = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/AcknowledgeResultPublication.php",
  );
  const worker = await text(
    "apps/platform/app/Jobs/AcademicOperations/RenderAcademicReport.php",
  );
  const queue = await text(
    "apps/platform/app/Domain/AcademicOperations/Actions/QueueAcademicReport.php",
  );

  assert.match(receipt, /Only a delivered or published result may be acknowledged/);
  assert.match(receipt, /firstOrCreate/);
  assert.match(receipt, /result\.publication\.acknowledged/);
  assert.match(worker, /PostgresTenantScope/);
  assert.match(worker, /databaseScope->activate/);
  assert.match(worker, /databaseScope->clear/);
  assert.match(worker, /artifact_checksum/);
  assert.match(worker, /artifact_size_bytes/);
  assert.match(worker, /retrying/);
  assert.match(queue, /RenderAcademicReport::dispatch/);
  assert.match(queue, /afterCommit/);
});

test("academic operations reconciliation blocks unsafe references, replay and float marks", async () => {
  const fixture = JSON.parse(
    await text(
      "tools/data-reconciliation/fixtures/smart-school-academic-operations-sanitized-sample.json",
    ),
  );
  const first = reconcileAcademicOperationsExport(fixture);
  const second = reconcileAcademicOperationsExport(fixture);

  assert.equal(first.source_fingerprint, second.source_fingerprint);
  assert.equal(first.contains_direct_identifiers, false);
  assert.equal(first.summary.ready_for_import, false);
  assert.ok(
    first.review_items.some(
      (item) => item.issue_type === "duplicate_attendance_source_event",
    ),
  );
  assert.ok(
    first.review_items.some(
      (item) => item.issue_type === "timetable_overlap",
    ),
  );
  assert.ok(
    first.review_items.some(
      (item) => item.issue_type === "invalid_assessment_result",
    ),
  );
});

test("product exposes interactive Phase 4 workflows and honest evidence boundaries", async () => {
  const shell = await text("app/platform-shell.tsx");
  const workspace = await text("app/academic-operations-workspace.tsx");
  const delivery = await text("app/delivery-data.ts");
  const phase = await text("docs/PHASE_4_ACCEPTANCE.md");

  assert.match(shell, /<AcademicOperationsWorkspace/);
  assert.match(workspace, /Morning attendance/);
  assert.match(workspace, /Staff attendance/);
  assert.match(workspace, /Correction approval queue/);
  assert.match(workspace, /Conflict-aware timetable/);
  assert.match(workspace, /Substitution approval desk/);
  assert.match(workspace, /Exam setup composer/);
  assert.match(workspace, /CBSE competency observations/);
  assert.match(workspace, /Validated marks entry/);
  assert.match(workspace, /Publication control/);
  assert.match(workspace, /Report worker queue/);
  assert.match(workspace, /Result acknowledgement/);
  assert.match(workspace, /visible records are clearly labelled rehearsal data until a Laravel runtime is connected/);
  assert.match(delivery, /title: "Attendance, timetable, exams & reports"[\s\S]*status: "In progress"/);
  assert.match(phase, /teacher\/admin source-connected vertical is implemented and executable runtime acceptance is pending/);
});

test("Phase 4 source, clients and acceptance files are present", async () => {
  for (const file of [
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/AttendanceRegisterController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/TimetableEntryController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/AssessmentMarksController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/ExamResultTransitionController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/AcademicReportController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/AttendanceCorrectionController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/StaffAttendanceRegisterController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/TimetableSubstitutionController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/ExamSetupController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/AssessmentExtensionEvidenceController.php",
    "apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/ResultAcknowledgementController.php",
    "apps/platform/app/Jobs/AcademicOperations/RenderAcademicReport.php",
    "apps/platform/tests/Unit/GradeCalculatorTest.php",
    "packages/api-contracts/generated/typescript/academic-operations-client.ts",
    "apps/mobile/lib/api/generated/academic_operations_api.dart",
    "docs/migration/PHASE_4_ACADEMIC_OPERATIONS_MAP.md",
    "docs/migration/phase-4-sample-rehearsal-report.json",
  ]) {
    await access(new URL(file, root));
  }
});
