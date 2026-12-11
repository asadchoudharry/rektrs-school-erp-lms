import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
const panel = await readFile(new URL("../app/subject-offering-panel.tsx", import.meta.url), "utf8");
const client = await readFile(new URL("../packages/api-contracts/generated/typescript/academic-operations-client.ts", import.meta.url), "utf8");
test("subject and exam offering choices use server-provided class and section labels", () => {
  assert.match(client, /section_name: string; class_name: string/);
  assert.match(panel, /o\.attributes\.class_name/);
  assert.match(panel, /o\.attributes\.section_name/);
  assert.doesNotMatch(panel, /academic_section_id\}\s*<\/option>/);
});
