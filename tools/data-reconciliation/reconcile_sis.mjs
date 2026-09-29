import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const requiredCollections = [
  "sessions",
  "classes",
  "sections",
  "class_sections",
  "students",
  "student_sessions",
];

const directIdentifierKey =
  /(?:^|_)(?:email|phone|mobile|password|token|secret|address|first_name|last_name|guardian_name|photo)(?:$|_)/i;

function canonicalJson(value) {
  if (Array.isArray(value)) {
    return `[${value.map(canonicalJson).join(",")}]`;
  }
  if (value !== null && typeof value === "object") {
    return `{${Object.entries(value)
      .sort(([left], [right]) => left.localeCompare(right))
      .map(([key, child]) => `${JSON.stringify(key)}:${canonicalJson(child)}`)
      .join(",")}}`;
  }
  return JSON.stringify(value);
}

function collectDirectIdentifierPaths(value, path = "$", matches = []) {
  if (Array.isArray(value)) {
    value.forEach((child, index) =>
      collectDirectIdentifierPaths(child, `${path}[${index}]`, matches),
    );
    return matches;
  }
  if (value !== null && typeof value === "object") {
    for (const [key, child] of Object.entries(value)) {
      const childPath = `${path}.${key}`;
      if (directIdentifierKey.test(key)) matches.push(childPath);
      collectDirectIdentifierPaths(child, childPath, matches);
    }
  }
  return matches;
}

function duplicateValues(rows, field) {
  const seen = new Map();
  for (const row of rows) {
    const value = String(row[field] ?? "");
    if (!value) continue;
    seen.set(value, [...(seen.get(value) ?? []), String(row.id ?? "unknown")]);
  }
  return [...seen.entries()]
    .filter(([, ids]) => ids.length > 1)
    .map(([value, ids]) => ({ value, ids }));
}

function check(name, status, sourceCount, targetCount, details = {}) {
  return {
    name,
    status,
    source_count: sourceCount,
    target_count: targetCount,
    difference:
      sourceCount === null || targetCount === null
        ? null
        : targetCount - sourceCount,
    details,
  };
}

export function reconcileSisExport(source, {
  sourceName = "smart-school-7.2-sanitized",
  sanitizedAt = "2026-07-28T00:00:00Z",
} = {}) {
  for (const collection of requiredCollections) {
    if (!Array.isArray(source[collection])) {
      throw new Error(`Missing required sanitized collection: ${collection}`);
    }
  }

  const identifierPaths = collectDirectIdentifierPaths(source);
  if (identifierPaths.length > 0) {
    throw new Error(
      `Direct identifier fields are forbidden in reconciliation input: ${identifierPaths.join(", ")}`,
    );
  }

  const reviews = [];
  const checks = [];
  const allRows = requiredCollections.flatMap((name) =>
    source[name].map((row) => ({ ...row, __table: name })),
  );

  const duplicateLegacyIds = [];
  for (const collection of requiredCollections) {
    for (const duplicate of duplicateValues(source[collection], "id")) {
      duplicateLegacyIds.push({ collection, ...duplicate });
      reviews.push({
        severity: "blocking",
        issue_type: "duplicate_legacy_id",
        source_table: collection,
        source_id: duplicate.value,
        payload: { row_ids: duplicate.ids },
      });
    }
  }
  const duplicateLegacyRows = duplicateLegacyIds.reduce(
    (total, duplicate) => total + duplicate.ids.length - 1,
    0,
  );
  checks.push(
    check(
      "Unique legacy row IDs per source table",
      duplicateLegacyIds.length === 0 ? "passed" : "blocked",
      allRows.length,
      allRows.length - duplicateLegacyRows,
      {
        duplicate_groups: duplicateLegacyIds.length,
        duplicate_rows: duplicateLegacyRows,
      },
    ),
  );

  const duplicateStudentNumbers = duplicateValues(source.students, "student_number");
  for (const duplicate of duplicateStudentNumbers) {
    reviews.push({
      severity: "blocking",
      issue_type: "duplicate_student_number",
      source_table: "students",
      source_id: duplicate.value,
      payload: { student_refs: duplicate.ids },
    });
  }
  checks.push(
    check(
      "Unique student numbers",
      duplicateStudentNumbers.length === 0 ? "passed" : "blocked",
      source.students.length,
      source.students.length - duplicateStudentNumbers.length,
      { duplicate_groups: duplicateStudentNumbers.length },
    ),
  );

  const studentIds = new Set(source.students.map((row) => String(row.id)));
  const sessionIds = new Set(source.sessions.map((row) => String(row.id)));
  const classIds = new Set(source.classes.map((row) => String(row.id)));
  const sectionIds = new Set(source.sections.map((row) => String(row.id)));

  const enrollmentReferenceChecks = [
    ["student_id", "students", studentIds, "orphan_enrollment_student"],
    ["session_id", "sessions", sessionIds, "orphan_enrollment_session"],
  ];

  for (const [field, target, knownIds, issueType] of enrollmentReferenceChecks) {
    const orphans = source.student_sessions.filter(
      (row) => !knownIds.has(String(row[field])),
    );
    for (const row of orphans) {
      reviews.push({
        severity: "blocking",
        issue_type: issueType,
        source_table: "student_session",
        source_id: String(row.id),
        payload: { [field]: row[field] },
      });
    }
    checks.push(
      check(
        `Enrollment ${target} references`,
        orphans.length === 0 ? "passed" : "blocked",
        source.student_sessions.length,
        source.student_sessions.length - orphans.length,
        { orphan_rows: orphans.length },
      ),
    );
  }

  const classSectionReferenceChecks = [
    ["class_id", "classes", classIds, "orphan_class_section_class"],
    ["section_id", "sections", sectionIds, "orphan_class_section_section"],
  ];

  for (const [field, target, knownIds, issueType] of classSectionReferenceChecks) {
    const orphans = source.class_sections.filter(
      (row) => !knownIds.has(String(row[field])),
    );
    for (const row of orphans) {
      reviews.push({
        severity: "blocking",
        issue_type: issueType,
        source_table: "class_sections",
        source_id: String(row.id),
        payload: { [field]: row[field] },
      });
    }
    checks.push(
      check(
        `Class-section ${target} references`,
        orphans.length === 0 ? "passed" : "blocked",
        source.class_sections.length,
        source.class_sections.length - orphans.length,
        { orphan_rows: orphans.length },
      ),
    );
  }

  const duplicateClassSectionPairs = duplicateValues(
    source.class_sections.map((row) => ({
      ...row,
      pair: `${row.class_id}:${row.section_id}`,
    })),
    "pair",
  );
  for (const duplicate of duplicateClassSectionPairs) {
    reviews.push({
      severity: "blocking",
      issue_type: "duplicate_class_section_pair",
      source_table: "class_sections",
      source_id: duplicate.value,
      payload: { class_section_refs: duplicate.ids },
    });
  }
  checks.push(
    check(
      "Unique class-section pairs",
      duplicateClassSectionPairs.length === 0 ? "passed" : "blocked",
      source.class_sections.length,
      source.class_sections.length - duplicateClassSectionPairs.length,
      { duplicate_groups: duplicateClassSectionPairs.length },
    ),
  );

  const validClassSectionPairs = new Set(
    source.class_sections
      .filter(
        (row) =>
          classIds.has(String(row.class_id)) &&
          sectionIds.has(String(row.section_id)),
      )
      .map((row) => `${row.class_id}:${row.section_id}`),
  );
  const invalidEnrollmentClassSections = source.student_sessions.filter(
    (row) =>
      !validClassSectionPairs.has(`${row.class_id}:${row.section_id}`),
  );
  for (const row of invalidEnrollmentClassSections) {
    reviews.push({
      severity: "blocking",
      issue_type: "invalid_enrollment_class_section",
      source_table: "student_session",
      source_id: String(row.id),
      payload: {
        class_id: row.class_id,
        section_id: row.section_id,
      },
    });
  }
  checks.push(
    check(
      "Enrollment class-section references",
      invalidEnrollmentClassSections.length === 0 ? "passed" : "blocked",
      source.student_sessions.length,
      source.student_sessions.length - invalidEnrollmentClassSections.length,
      { orphan_rows: invalidEnrollmentClassSections.length },
    ),
  );

  const activePairs = duplicateValues(
    source.student_sessions
      .filter((row) => row.status === "active")
      .map((row) => ({
        ...row,
        pair: `${row.student_id}:${row.session_id}`,
      })),
    "pair",
  );
  for (const duplicate of activePairs) {
    reviews.push({
      severity: "blocking",
      issue_type: "multiple_active_enrollments",
      source_table: "student_session",
      source_id: duplicate.value,
      payload: { enrollment_refs: duplicate.ids },
    });
  }
  checks.push(
    check(
      "One active enrollment per student and session",
      activePairs.length === 0 ? "passed" : "blocked",
      source.student_sessions.length,
      source.student_sessions.length - activePairs.length,
      { duplicate_active_pairs: activePairs.length },
    ),
  );

  checks.push(
    check(
      "Required source collections",
      "passed",
      requiredCollections.length,
      requiredCollections.length,
      { collections: requiredCollections },
    ),
  );
  checks.push(
    check("Sanitized field boundary", "passed", 0, 0, {
      forbidden_identifier_fields: 0,
    }),
  );

  const observedCounts = Object.fromEntries(
    requiredCollections.map((name) => [name, source[name].length]),
  );
  const expectedCounts = {
    ...observedCounts,
    ...(source.expected_counts ?? {}),
  };

  return {
    source_name: sourceName,
    source_fingerprint: createHash("sha256")
      .update(canonicalJson(source))
      .digest("hex"),
    sanitized_at: sanitizedAt,
    contains_direct_identifiers: false,
    expected_counts: expectedCounts,
    observed_counts: observedCounts,
    checks,
    review_items: reviews,
    summary: {
      checks_total: checks.length,
      checks_passed: checks.filter((item) => item.status === "passed").length,
      checks_blocked: checks.filter((item) => item.status === "blocked").length,
      review_items: reviews.length,
      ready_for_import: reviews.every((item) => item.severity !== "blocking"),
    },
  };
}

async function main() {
  const [inputPath, outputPath] = process.argv.slice(2);
  if (!inputPath || !outputPath) {
    throw new Error(
      "Usage: node reconcile_sis.mjs <sanitized-source.json> <report.json>",
    );
  }
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileSisExport(source);
  await writeFile(outputPath, `${JSON.stringify(report, null, 2)}\n`, "utf8");
}

if (
  process.argv[1] &&
  import.meta.url === pathToFileURL(process.argv[1]).href
) {
  await main();
}
