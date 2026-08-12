import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

test("academic query routes expose five authenticated read models", async () => {
  const [routes, provider] = await Promise.all([
    read("apps/platform/routes/api.php"),
    read("apps/platform/app/Providers/AppServiceProvider.php"),
  ]);

  for (const [path, action] of [
    ["academic-operations/overview", "overview"],
    ["academic-operations/attendance", "attendance"],
    ["academic-operations/timetable", "timetable"],
    ["academic-operations/exam-workspace", "exams"],
    ["academic-operations/report-jobs", "reports"],
  ]) {
    assert.match(routes, new RegExp(`Route::get\\('${path}', \\[AcademicOperationsQueryController::class, '${action}'\\]\\)`));
  }

  for (const ability of [
    "academic_operations.overview.read",
    "attendance.registers.read",
    "timetable.entries.read",
    "exams.read",
    "academic_reports.read",
  ]) assert.match(provider, new RegExp(`'${ability.replaceAll(".", "\\.")}'`));
});

test("academic reads are tenant-contextual, teacher-scoped and minimum-disclosure", async () => {
  const controller = await read("apps/platform/app/Http/Controllers/Api/V1/AcademicOperations/AcademicOperationsQueryController.php");

  for (const column of ["institution_id", "campus_id", "academic_session_id"]) {
    assert.match(controller, new RegExp(`\\$scope\\['${column}'\\]`));
  }
  assert.match(controller, /where\('tenant_id', \$context->tenantId\(\)\)/);
  assert.match(controller, /teacher_scoped/);
  assert.match(controller, /teacherAttendanceScope/);
  assert.match(controller, /teacherTimetableScope/);
  assert.match(controller, /teacherExamScope/);
  assert.match(controller, /authorizeTeacherSection/);
  assert.match(controller, /where\('requested_by', \$scope\['user_id'\]\)/);
  assert.doesNotMatch(controller, /storage_path/);
  assert.match(controller, /download_authorized/);
  assert.match(controller, /artifact_checksum/);
});

test("OpenAPI, TypeScript and Flutter clients stay aligned on academic reads", async () => {
  const [openapi, typescript, flutter] = await Promise.all([
    read("packages/api-contracts/openapi.yaml"),
    read("packages/api-contracts/generated/typescript/academic-operations-client.ts"),
    read("apps/mobile/lib/api/generated/academic_operations_api.dart"),
  ]);

  for (const operation of [
    "getAcademicOperationsOverview",
    "getAcademicAttendanceView",
    "getAcademicTimetableView",
    "getAcademicExamWorkspace",
    "getAcademicReportJobs",
  ]) {
    assert.equal((openapi.match(new RegExp(`operationId: ${operation}`, "g")) ?? []).length, 1);
  }
  for (const method of ["getOverview", "getAttendance", "getTimetable", "getExamWorkspace", "getReportJobs"]) {
    assert.match(typescript, new RegExp(`${method}\\(`));
    assert.match(flutter, new RegExp(`${method}\\(`));
  }
  for (const query of ["academic_section_id", "assessment_id", "per_page"]) {
    assert.match(openapi, new RegExp(`name: ${query}`));
    assert.match(typescript, new RegExp(query));
    assert.match(flutter, new RegExp(query));
  }
  assert.match(typescript, /request<AcademicOperationsOverviewDocument>\("GET"/);
  assert.match(flutter, /'GET',\s*'\/api\/v1\/academic-operations\/overview'/);
});

test("connected UI keeps credentials ephemeral and invokes authoritative commands", async () => {
  const [runtime, workspace] = await Promise.all([
    read("app/academic-operations-runtime.ts"),
    read("app/academic-operations-workspace.tsx"),
  ]);

  assert.doesNotMatch(runtime, /localStorage|sessionStorage|indexedDB/);
  assert.match(runtime, /https:|localhost/);
  for (const readMethod of ["getOverview", "getAttendance", "getTimetable", "getExamWorkspace", "getReportJobs"]) {
    assert.match(workspace, new RegExp(`client\\.${readMethod}\\(`));
  }
  for (const command of [
    "submitAttendanceRegister",
    "decideAttendanceCorrection",
    "createTimetableEntry",
    "decideTimetableSubstitution",
    "recordAssessmentMarks",
    "lockExamResults",
    "approveExamResults",
    "publishExamResults",
    "queueAcademicReport",
  ]) assert.match(workspace, new RegExp(`client\\.${command}\\(`));
  assert.match(workspace, /server-authoritative role and tenant scope/);
  assert.match(workspace, /runtime and approved-data acceptance remain open/);
});
