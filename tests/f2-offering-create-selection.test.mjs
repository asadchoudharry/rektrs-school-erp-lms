import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const panel = await readFile(new URL("../app/subject-offering-panel.tsx", import.meta.url), "utf8");

test("offering creation excludes subjects already assigned to the selected section", () => {
  assert.match(panel, /const availableSubjects = subjects\.filter/);
  assert.match(panel, /offering\.attributes\.academic_section_id === sectionId/);
  assert.match(panel, /offering\.attributes\.subject_id === subject\.id/);
  assert.match(panel, /availableSubjects\.map/);
  assert.match(panel, /setSectionId\(e\.target\.value\); setSubjectId\(""\)/);
  assert.match(panel, /!availableSubjects\.some\(subject => subject\.id === subjectId\)/);
});

test("offering creation passes optional credits without coercing blank input to zero", () => {
  assert.match(panel, /credits: offeringCredits\.trim\(\) === "" \? null : Number\(offeringCredits\)/);
  assert.match(panel, /!validOfferingCredits/);
  assert.match(panel, /setOfferingCredits\(""\)/);
});
