import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");
const [panel, workspace, request] = await Promise.all([
  read("app/subject-offering-panel.tsx"),
  read("app/school-academic-workspace.tsx"),
  read("apps/platform/app/Http/Requests/CreateSubjectOfferingRequest.php"),
]);
test("exam workspace passes structure for readable class and section labels", () => {
  assert.match(workspace, /ExamsTab session=\{session\} structure=\{structure\}/);
  assert.match(workspace, /structure: Structure \| null/);
  assert.match(workspace, /selectedAssessment\?\.class_name/);
  assert.match(workspace, /selectedAssessment\?\.section_name/);
  assert.match(workspace, /selectedAssessment\?\.subject_name/);
});
test("each selected offering owns its assessment title and mark values", () => {
  assert.match(panel, /useState<Record<string, \{ title: string; maximumMarks: string; passMarks: string \}>>\(\{\}\)/);
  assert.match(panel, /const assessments = selectedOfferings\.map/);
  assert.match(panel, /maximum_marks: draft\.maximumMarks/);
  assert.match(panel, /pass_marks: draft\.passMarks/);
  assert.match(panel, /title: draft\.title\.trim\(\)/);
});
test("duplicate offering tuple is rejected at request validation", () => {
  assert.match(request, /Rule::unique\('subject_offerings', 'subject_id'\)/);
  assert.match(request, /where\('tenant_id', app\(TenantContext::class\)->tenantId\(\)\)/);
  assert.match(request, /where\('academic_session_id', \$this->input\('academic_session_id'\)\)/);
  assert.match(request, /where\('academic_section_id', \$this->input\('academic_section_id'\)\)/);
});
