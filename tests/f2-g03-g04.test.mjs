import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");
const [panel, workspace, request] = await Promise.all([
  read("app/subject-offering-panel.tsx"),
  read("app/school-academic-workspace.tsx"),
  read("apps/platform/app/Http/Requests/CreateSubjectOfferingRequest.php"),
]);

test("exam setup shows class and section names rather than section UUIDs", () => {
  assert.match(workspace, /ExamsTab session=\{session\} structure=\{structure\}/);
  assert.match(panel, /structure\?\.programs\.flatMap/);
  assert.match(panel, /sections\.find\(section => section\.id === o\.attributes\.academic_section_id\)\?\.label/);
});

test("every selected offering has independent title, maximum marks and pass marks", () => {
  assert.match(panel, /assessmentDrafts: Record<string, \{ title: string; maximumMarks: string; passMarks: string \}>/);
  assert.match(panel, /const assessments = selectedOfferings\.map/);
  assert.match(panel, /draft\.maximumMarks/);
  assert.match(panel, /draft\.passMarks/);
  assert.match(panel, /draft\.title\.trim\(\)/);
  assert.match(panel, /assessments\s*\}\)/);
});

test("duplicate offering tuple is rejected by scoped request validation", () => {
  assert.match(request, /Rule::unique\('subject_offerings', 'subject_id'\)/);
  assert.match(request, /where\('tenant_id', app\(TenantContext::class\)->tenantId\(\)\)/);
  assert.match(request, /where\('academic_session_id', \$this->input\('academic_session_id'\)\)/);
  assert.match(request, /where\('academic_section_id', \$this->input\('academic_section_id'\)\)/);
});
