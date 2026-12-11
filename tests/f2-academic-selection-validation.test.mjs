import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const panel = await readFile(new URL("../app/subject-offering-panel.tsx", import.meta.url), "utf8");
const workspace = await readFile(new URL("../app/school-academic-workspace.tsx", import.meta.url), "utf8");

test("exam form shares decimal and title validation across submit and disabled state", () => {
  assert.match(panel, /function validAssessmentDraft/);
  assert.match(panel, /decimal\.test\(draft\.maximumMarks\) && decimal\.test\(draft\.passMarks\)/);
  assert.match(panel, /if \(!validAssessmentDraft\(draft\)\)/);
  assert.match(panel, /!validAssessmentDraft\(assessmentDrafts\[id\]\)/);
  assert.match(panel, /!offerings\.some\(row => row\.id === id && row\.attributes\.status === "active"\)/);
});

test("timetable cannot submit a stale offering or invalid time range", () => {
  assert.match(workspace, /if \(busy \|\| loading \|\| !selectedOffering \|\| !capabilities\?\.manage_timetable/);
  assert.match(workspace, /endsAt <= startsAt/);
  assert.match(workspace, /disabled=\{busy \|\| loading \|\| !capabilities\?\.manage_timetable \|\| !selectedOffering/);
});
