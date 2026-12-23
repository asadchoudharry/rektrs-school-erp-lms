import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const panel = await readFile(new URL("../app/subject-offering-panel.tsx", import.meta.url), "utf8");

test("offering editor exposes existing credits, validated nullable credits and status", () => {
  assert.match(panel, /credits: String\(o\.attributes\.credits \?\? ""\)/);
  assert.match(panel, /max="9999.99" step="0.01"/);
  assert.match(panel, /client\.updateSubjectOffering\(editing\.id, \{ credits: credits === "" \? null : Number\(credits\), status: editing\.status \}\)/);
  assert.match(panel, /!editing \|\| !writable \|\| busy \|\| loading/);
  assert.match(panel, /aria-label="Edit subject offering"/);
});

test("deletion requires a separate confirmation, with cancellation and permission checks", () => {
  assert.match(panel, /onClick=\{\(\) => \{ setError\(""\); setNotice\(""\); setDeleteId\(o\.id\); \}\}/);
  assert.match(panel, /aria-label="Confirm offering deletion"/);
  assert.match(panel, /onClick=\{\(\) => void confirmDelete\(\)\}/);
  assert.match(panel, /!deleting \|\| !writable \|\| busy \|\| loading/);
  assert.match(panel, /onClick=\{\(\) => setDeleteId\(null\)\}/);
  assert.equal((panel.match(/client\.deleteSubjectOffering\(/g) ?? []).length, 1);
});
