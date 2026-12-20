import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [workspace, runtime, shell, layout, client] = await Promise.all([
  read("app/school-academic-workspace.tsx"),
  read("app/school-academic-runtime.ts"),
  read("app/school-app-shell.tsx"),
  read("app/layout.tsx"),
  read("packages/api-contracts/generated/typescript/academic-operations-client.ts"),
]);

test("academic routes reuse the canonical School session instead of creating another login", () => {
  assert.match(workspace, /session\.clients\.academic/);
  assert.match(workspace, /session\.clients\.sis/);
  assert.match(workspace, /shared School session/i);
  assert.doesNotMatch(workspace + runtime, /connectAcademicRuntime|AcademicRuntimeCredentials|\/api\/v1\/auth\/tokens/);
  assert.doesNotMatch(workspace + runtime, /localStorage|sessionStorage|indexedDB/i);
  assert.doesNotMatch(workspace, />Tenant ID<|>Institution ID<|>Campus ID<|>Academic session ID</i);
});

test("canonical academic routes open the dedicated workspace without a generic prefetch", () => {
  assert.match(shell, /import SchoolAcademicWorkspace/);
  assert.match(shell, /route\.id === "academics" \|\| route\.id === "attendance" \|\| route\.id === "timetable" \|\| route\.id === "examinations"/);
  const dedicatedWorkspace = shell.match(/const dedicatedWorkspace = ([^;]+);/)?.[1];
  assert.ok(dedicatedWorkspace, "dedicated workspace selector must exist");
  const dedicatedRoutes = dedicatedWorkspace.split("||").map((term) => term.trim());
  assert.ok(dedicatedRoutes.includes("dedicatedSis"));
  assert.ok(dedicatedRoutes.includes("dedicatedAcademic"));
  assert.match(shell, /if \(!allowed \|\| dedicatedWorkspace\) return;/);
  assert.match(shell, /<SchoolAcademicWorkspace session=\{session\} routeId=\{route\.id\} \/>/);
});

test("academic workspace is live-only and reads structure, attendance, timetable and exams", () => {
  for (const call of ["sis.getAcademicStructure", "academic.getOverview", "academic.getAttendance", "academic.getTimetable", "academic.getExamWorkspace"]) {
    assert.match(workspace, new RegExp(call.replaceAll(".", "\\.")));
  }
  assert.doesNotMatch(workspace, /attendanceSeed|scheduleDays|examRows|marksSeed|rehearsal|sample student/i);
  assert.match(workspace, /SUBJECT OFFERINGS & TEACHER LINKS/);
  assert.match(workspace, /dedicated subject-offering reassignment is not present in the generated API contract/i);
});

test("attendance commands stay capability-aware and correction-governed", () => {
  for (const call of ["submitAttendanceRegister", "requestAttendanceCorrection", "decideAttendanceCorrection"]) {
    assert.match(workspace, new RegExp(call));
    assert.match(client, new RegExp(call));
  }
  assert.match(workspace, /capabilities\?\.submit_attendance/);
  assert.match(workspace, /capabilities\?\.request_attendance_correction/);
  assert.match(workspace, /capabilities\?\.approve_attendance_correction/);
  assert.match(workspace, /schoolAcademicIdempotencyKey\("academic-attendance"\)/);
});

test("timetable keeps conflicts visible and substitution maker-checker separate", () => {
  for (const call of ["createTimetableEntry", "requestTimetableSubstitution", "decideTimetableSubstitution"]) {
    assert.match(workspace, new RegExp(call));
    assert.match(client, new RegExp(call));
  }
  assert.match(workspace, /CONFLICT CONTROL/);
  assert.match(workspace, /SUBSTITUTION WORKFLOW/);
  assert.match(workspace, /capabilities\?\.manage_timetable/);
  assert.match(workspace, /capabilities\?\.request_substitution/);
  assert.match(workspace, /capabilities\?\.approve_substitution/);
});

test("exam result progression maps to server capabilities", () => {
  for (const call of ["recordAssessmentMarks", "lockExamResults", "approveExamResults", "publishExamResults"]) {
    assert.match(workspace, new RegExp(call));
    assert.match(client, new RegExp(call));
  }
  assert.match(workspace, /capabilities\?\.enter_marks/);
  assert.match(workspace, /capabilities\?\.lock_marks/);
  assert.match(workspace, /capabilities\?\.approve_results/);
  assert.match(workspace, /capabilities\?\.publish_results/);
  assert.match(workspace, /RESULT STATE MACHINE/);
});

test("academic workspace styling is globally loaded and responsive", async () => {
  assert.match(layout, /school-academic-workspace\.css/);
  const styles = await read("app/school-academic-workspace.css");
  assert.match(styles, /school-academic-workspace/);
  assert.match(styles, /@media\(max-width:620px\)/);
  assert.match(styles, /prefers-reduced-motion/);
});
