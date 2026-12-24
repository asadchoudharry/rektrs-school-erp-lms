import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [workspace, runtime, shell, layout, styles] = await Promise.all([
  read("app/school-sis-workspace.tsx"),
  read("app/school-sis-runtime.ts"),
  read("app/school-app-shell.tsx"),
  read("app/layout.tsx"),
  read("app/school-sis-workspace.css"),
]);

test("students route uses the shared School session instead of a second SIS login", () => {
  assert.match(shell, /SchoolSisWorkspace/);
  assert.match(shell, /route\.id === "students"/);
  assert.match(shell, /<SchoolSisWorkspace session=\{session\} \/>/);
  assert.match(workspace, /session\.clients\.sis/);
  assert.doesNotMatch(workspace, /connectSisRuntime|RuntimeConnectionModal|Tenant ID|Institution ID|Campus ID|Academic session ID/);
  assert.doesNotMatch(workspace, /localStorage|sessionStorage|indexedDB/i);
});

test("live SIS workspace contains the operational student governance tabs", () => {
  for (const label of ["Student Register", "Profile Corrections", "Households & Duplicates", "Academic Structure", "Lifecycle Controls", "Student / Guardian View"]) {
    assert.match(workspace, new RegExp(label.replaceAll("/", "\\/")));
  }
  for (const call of [
    "listStudents", "getStudent", "getAcademicStructure", "listHouseholds", "listHouseholdTransfers",
    "listDuplicateCases", "requestProfileCorrection", "decideProfileCorrection", "requestHouseholdTransfer",
    "decideHouseholdTransfer", "requestDuplicateReview", "decideDuplicateReview", "promoteStudent",
    "transferStudent", "withdrawStudent", "graduateStudent", "readmitStudent", "getPortalView",
  ]) assert.match(workspace, new RegExp(call));
});

test("SIS workspace is live-only and keeps server authorization authoritative", () => {
  assert.match(workspace, /never falls back to sample student records/);
  assert.doesNotMatch(workspace, /seedStudents|Rehearsal dataset|Academic structure rehearsal|Connect SIS/);
  assert.match(workspace, /schoolPermissionAbility/);
  assert.match(workspace, /sis\.students\.profile\.correct/);
  assert.match(workspace, /sis\.households\.transfer\.approve/);
  assert.match(workspace, /sis\.duplicates\.approve/);
  assert.match(workspace, /sis\.portal\.self/);
  assert.match(runtime, /crypto\.randomUUID/);
  assert.match(runtime, /SHA-256/);
});

test("SIS styling is loaded globally, responsive and reduced-motion safe", () => {
  assert.match(layout, /school-sis-workspace\.css/);
  assert.match(styles, /school-sis-two-column/);
  assert.match(styles, /school-sis-governance-grid/);
  assert.match(styles, /school-sis-form-grid/);
  assert.match(styles, /@media\(max-width:820px\)/);
  assert.match(styles, /prefers-reduced-motion/);
});
