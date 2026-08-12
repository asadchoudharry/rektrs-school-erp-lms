import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const requiredCollections = [
  "enrollments",
  "staff_memberships",
  "attendance_registers",
  "attendance_entries",
  "staff_attendance_entries",
  "timetable_entries",
  "exams",
  "exam_assessments",
  "assessment_results",
];

const directIdentifierKey =
  /(?:^|_)(?:email|phone|mobile|password|token|secret|address|first_name|last_name|guardian_name|photo)(?:$|_)/i;

function canonicalJson(value) {
  if (Array.isArray(value)) return `[${value.map(canonicalJson).join(",")}]`;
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

function resultCheck(name, sourceCount, blockedRows, details = {}) {
  return {
    name,
    status: blockedRows.length === 0 ? "passed" : "blocked",
    source_count: sourceCount,
    target_count: sourceCount - blockedRows.length,
    difference: -blockedRows.length,
    details: { ...details, blocked_rows: blockedRows.length },
  };
}

function overlaps(left, right) {
  return (
    left.weekday === right.weekday &&
    left.starts_at < right.ends_at &&
    left.ends_at > right.starts_at
  );
}

export function reconcileAcademicOperationsExport(source, {
  sourceName = "smart-school-7.2-academic-operations-sanitized",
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

  const checks = [];
  const reviewItems = [];
  const enrollmentIds = new Set(source.enrollments.map((row) => String(row.id)));
  const membershipIds = new Set(
    source.staff_memberships.map((row) => String(row.id)),
  );
  const registerIds = new Set(
    source.attendance_registers.map((row) => String(row.id)),
  );
  const examIds = new Set(source.exams.map((row) => String(row.id)));
  const assessmentIds = new Set(
    source.exam_assessments.map((row) => String(row.id)),
  );

  const orphanAttendance = source.attendance_entries.filter(
    (row) =>
      !enrollmentIds.has(String(row.enrollment_id)) ||
      !registerIds.has(String(row.register_id)),
  );
  orphanAttendance.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "orphan_student_attendance_reference",
      source_table: "student_subject_attendances",
      source_id: String(row.id),
    }),
  );
  checks.push(
    resultCheck(
      "Learner attendance enrollment/register references",
      source.attendance_entries.length,
      orphanAttendance,
    ),
  );

  const duplicateEvents = duplicateValues(
    [
      ...source.attendance_entries,
      ...source.staff_attendance_entries,
    ],
    "source_event_id",
  );
  duplicateEvents.forEach((duplicate) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "duplicate_attendance_source_event",
      source_table: "attendance",
      source_id: duplicate.value,
      payload: { row_ids: duplicate.ids },
    }),
  );
  checks.push(
    resultCheck(
      "QR/offline source-event uniqueness",
      source.attendance_entries.length +
        source.staff_attendance_entries.length,
      duplicateEvents,
      { duplicate_groups: duplicateEvents.length },
    ),
  );

  const orphanStaffAttendance = source.staff_attendance_entries.filter(
    (row) => !membershipIds.has(String(row.staff_membership_id)),
  );
  orphanStaffAttendance.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "orphan_staff_attendance_membership",
      source_table: "staff_attendance",
      source_id: String(row.id),
    }),
  );
  checks.push(
    resultCheck(
      "Staff attendance membership references",
      source.staff_attendance_entries.length,
      orphanStaffAttendance,
    ),
  );

  const timetableConflicts = [];
  for (let leftIndex = 0; leftIndex < source.timetable_entries.length; leftIndex++) {
    for (
      let rightIndex = leftIndex + 1;
      rightIndex < source.timetable_entries.length;
      rightIndex++
    ) {
      const left = source.timetable_entries[leftIndex];
      const right = source.timetable_entries[rightIndex];
      if (!overlaps(left, right)) continue;
      const resources = ["section_id", "teacher_id", "room_code"].filter(
        (field) => left[field] && left[field] === right[field],
      );
      if (resources.length > 0) {
        timetableConflicts.push({ left: left.id, right: right.id, resources });
      }
    }
  }
  timetableConflicts.forEach((conflict) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "timetable_overlap",
      source_table: "subject_timetable",
      source_id: `${conflict.left}:${conflict.right}`,
      payload: { resources: conflict.resources },
    }),
  );
  checks.push(
    resultCheck(
      "Teacher, room and section timetable overlaps",
      source.timetable_entries.length,
      timetableConflicts,
      { conflict_pairs: timetableConflicts.length },
    ),
  );

  const orphanAssessments = source.exam_assessments.filter(
    (row) => !examIds.has(String(row.exam_id)),
  );
  orphanAssessments.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "orphan_exam_assessment",
      source_table: "exam_schedules",
      source_id: String(row.id),
    }),
  );
  checks.push(
    resultCheck(
      "Exam assessment references",
      source.exam_assessments.length,
      orphanAssessments,
    ),
  );

  const invalidResults = source.assessment_results.filter(
    (row) =>
      !assessmentIds.has(String(row.assessment_id)) ||
      !enrollmentIds.has(String(row.enrollment_id)) ||
      (row.marks !== null && typeof row.marks !== "string") ||
      (typeof row.marks === "string" &&
        !/^\d{1,6}(?:\.\d{1,2})?$/.test(row.marks)),
  );
  invalidResults.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_assessment_result",
      source_table: "exam_group_exam_results",
      source_id: String(row.id),
      payload: {
        marks_must_be_decimal_string: row.marks !== null,
      },
    }),
  );
  checks.push(
    resultCheck(
      "Assessment result references and fixed-point marks",
      source.assessment_results.length,
      invalidResults,
    ),
  );

  checks.push({
    name: "Sanitized field boundary",
    status: "passed",
    source_count: 0,
    target_count: 0,
    difference: 0,
    details: { forbidden_identifier_fields: 0 },
  });

  const observedCounts = Object.fromEntries(
    requiredCollections.map((name) => [name, source[name].length]),
  );

  return {
    source_name: sourceName,
    source_fingerprint: createHash("sha256")
      .update(canonicalJson(source))
      .digest("hex"),
    sanitized_at: sanitizedAt,
    contains_direct_identifiers: false,
    expected_counts: { ...observedCounts, ...(source.expected_counts ?? {}) },
    observed_counts: observedCounts,
    checks,
    review_items: reviewItems,
    summary: {
      checks_total: checks.length,
      checks_passed: checks.filter((item) => item.status === "passed").length,
      checks_blocked: checks.filter((item) => item.status === "blocked").length,
      review_items: reviewItems.length,
      ready_for_import: reviewItems.every(
        (item) => item.severity !== "blocking",
      ),
    },
  };
}

async function main() {
  const [inputPath, outputPath] = process.argv.slice(2);
  if (!inputPath || !outputPath) {
    throw new Error(
      "Usage: node reconcile_academic_operations.mjs <sanitized-source.json> <report.json>",
    );
  }
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileAcademicOperationsExport(source);
  await writeFile(outputPath, `${JSON.stringify(report, null, 2)}\n`, "utf8");
}

if (
  process.argv[1] &&
  import.meta.url === pathToFileURL(process.argv[1]).href
) {
  await main();
}
