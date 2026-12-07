import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");
const [contract, typescript, flutter] = await Promise.all([
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/academic-operations-client.ts"),
  read("apps/mobile/lib/api/generated/academic_operations_api.dart"),
]);

test("offering mutations use an item path, not the collection path", () => {
  const collection = contract.split("  /api/v1/academics/subject-offerings:\n")[1].split("\n  /api/")[0];
  const item = contract.split("  /api/v1/academics/subject-offerings/{subjectOffering}:\n")[1].split("\n  /api/")[0];
  assert.match(collection, /operationId: listSubjectOfferings/);
  assert.match(collection, /operationId: createSubjectOffering/);
  assert.doesNotMatch(collection, /operationId: (update|delete)SubjectOffering/);
  assert.match(item, /operationId: updateSubjectOffering/);
  assert.match(item, /operationId: deleteSubjectOffering/);
  assert.match(item, /name: subjectOffering, in: path, required: true/);
  assert.match(item, /"422"/);
});

test("subject and offering list/create/update/delete methods exist in both generated clients", () => {
  for (const method of ["getSubjects", "createSubject", "getSubjectOfferings", "createSubjectOffering", "updateSubjectOffering", "deleteSubjectOffering"]) {
    assert.ok(typescript.includes(method + "("), "TypeScript " + method);
    assert.ok(flutter.includes(method + "("), "Flutter " + method);
  }
  for (const field of ["academic_session_id", "academic_section_id", "subject_id", "per_page"]) {
    assert.ok(typescript.includes(field));
    assert.ok(flutter.includes(field));
  }
  for (const field of ["class_name", "section_name", "section_code"]) {
    assert.ok(contract.includes(field + ": { type: string }"));
    assert.ok(typescript.includes(field + ": string"));
  }
});
