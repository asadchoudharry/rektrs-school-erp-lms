import { createHash, createHmac, randomUUID } from "node:crypto";
import { chmod, readFile, rename, rm, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;
const HASH_PATTERN = /^[a-f0-9]{64}$/;
const SUPPORTED_STUDENT_STATUSES = new Set(["active", "withdrawn", "graduated", "inactive"]);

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

function sha256(value) {
  const input = typeof value === "string" ? value : canonicalJson(value);
  return createHash("sha256").update(input).digest("hex");
}

function requirePseudonymizationKey(key) {
  if (typeof key !== "string" || key.length < 32) {
    throw new Error("SMART_SCHOOL_PSEUDONYMIZATION_KEY must be at least 32 characters");
  }
  return key;
}

function pseudonym(key, namespace, value) {
  return createHmac("sha256", key)
    .update(namespace + "\u0000" + String(value))
    .digest("hex");
}

function nonEmpty(value, field, max = 180) {
  if (typeof value !== "string" || value.trim() === "" || value.trim().length > max) {
    throw new Error(`${field} must be a non-empty string no longer than ${max} characters`);
  }
  return value.trim();
}

function nullableString(value, field, max) {
  if (value === null || value === undefined || value === "") return null;
  return nonEmpty(value, field, max);
}

function localTodayIso() {
  const now = new Date();
  return [
    now.getFullYear(),
    String(now.getMonth() + 1).padStart(2, "0"),
    String(now.getDate()).padStart(2, "0"),
  ].join("-");
}

function validDate(value, field, nullable = false) {
  if (nullable && (value === null || value === undefined || value === "")) return null;
  if (typeof value !== "string" || !DATE_PATTERN.test(value)) {
    throw new Error(`${field} must be an ISO date`);
  }
  const parsed = new Date(value + "T00:00:00Z");
  if (Number.isNaN(parsed.getTime()) || parsed.toISOString().slice(0, 10) !== value) {
    throw new Error(`${field} must be a real calendar date`);
  }
  return value;
}

function normalizeEmail(value, field) {
  const email = nullableString(value, field, 254);
  if (email === null) return null;
  const normalized = email.toLowerCase();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(normalized)) throw new Error(`${field} must be a valid email`);
  return normalized;
}

function normalizePhone(value, field) {
  const phone = nullableString(value, field, 40);
  if (phone === null) return null;
  const normalized = phone.replace(/[^\d+]/g, "");
  if (normalized.length < 6 || normalized.length > 24) throw new Error(`${field} must be a usable phone number`);
  return normalized;
}

function array(value, field) {
  if (!Array.isArray(value)) throw new Error(`${field} must be an array`);
  return value;
}

function hashEquals(left, right) {
  return typeof left === "string" && typeof right === "string" &&
    left.length === right.length && left === right;
}

function optionalBoolean(value, field, fallback) {
  if (value === undefined) return fallback;
  if (typeof value !== "boolean") throw new Error(`${field} must be a boolean when provided`);
  return value;
}

function mapUnique(rows, field, label) {
  const result = new Map();
  for (const row of rows) {
    const key = nonEmpty(row?.[field], `${label}.${field}`, 128);
    if (result.has(key)) throw new Error(`${label} contains duplicate ${field}: ${key}`);
    result.set(key, row);
  }
  return result;
}

function exactCoverage(expected, actual, label) {
  const expectedSet = new Set(expected);
  const actualSet = new Set(actual);
  const missing = [...expectedSet].filter((key) => !actualSet.has(key));
  const extra = [...actualSet].filter((key) => !expectedSet.has(key));
  if (missing.length || extra.length) {
    throw new Error(`${label} coverage mismatch; missing=${missing.length}, extra=${extra.length}`);
  }
}

function validatePlan(plan) {
  if (plan?.plan_version !== "sis-import-plan-v1" || plan?.source_system !== "smart_school_7_2") {
    throw new Error("A Smart School SIS import plan v1 is required");
  }
  for (const field of ["source_sha256", "projection_checksum", "mapping_checksum", "plan_checksum"]) {
    if (!HASH_PATTERN.test(String(plan?.[field] ?? ""))) throw new Error(`plan.${field} must be a SHA-256 checksum`);
  }
  const core = { ...plan };
  delete core.plan_checksum;
  if (sha256(core) !== plan.plan_checksum) throw new Error("plan_checksum does not match canonical plan content");
  if (plan.contains_direct_identifiers !== false || plan.requires_privileged_pii_execution !== true) {
    throw new Error("The approved structural plan must remain privacy-safe and explicitly require privileged PII execution");
  }
  const context = plan.target_context ?? {};
  for (const field of ["tenant_id", "institution_id", "campus_id"]) {
    if (!UUID_PATTERN.test(String(context[field] ?? ""))) throw new Error(`plan.target_context.${field} must be a UUID`);
  }
  array(plan.sessions, "plan.sessions");
  array(plan.students, "plan.students");
  array(plan.enrollments, "plan.enrollments");
}

function normalizeHouseholds(payload) {
  const rows = array(payload.households, "payload.households").map((row, index) => ({
    source_ref: nonEmpty(row?.source_ref, `households[${index}].source_ref`, 128),
    display_name: nonEmpty(row?.display_name, `households[${index}].display_name`, 180),
    primary_language: nullableString(row?.primary_language, `households[${index}].primary_language`, 12),
    status: nonEmpty(row?.status ?? "active", `households[${index}].status`, 24),
  }));
  mapUnique(rows, "source_ref", "households");
  return rows.sort((a, b) => a.source_ref.localeCompare(b.source_ref));
}

function normalizeGuardians(payload, householdRefs) {
  const rows = array(payload.guardians, "payload.guardians").map((row, index) => {
    const email = normalizeEmail(row?.email, `guardians[${index}].email`);
    const phone = normalizePhone(row?.phone, `guardians[${index}].phone`);
    if (email === null && phone === null) throw new Error(`guardians[${index}] requires email or phone evidence`);
    const householdRef = nonEmpty(row?.household_source_ref, `guardians[${index}].household_source_ref`, 128);
    if (!householdRefs.has(householdRef)) throw new Error(`guardians[${index}] references an unknown household`);
    return {
      source_ref: nonEmpty(row?.source_ref, `guardians[${index}].source_ref`, 128),
      household_source_ref: householdRef,
      given_name: nonEmpty(row?.given_name, `guardians[${index}].given_name`, 100),
      family_name: nullableString(row?.family_name, `guardians[${index}].family_name`, 100),
      email,
      email_hash: email === null ? null : sha256(email),
      phone,
      phone_hash: phone === null ? null : sha256(phone),
      status: nonEmpty(row?.status ?? "active", `guardians[${index}].status`, 24),
    };
  });
  mapUnique(rows, "source_ref", "guardians");
  const contactOwners = new Map();
  for (const row of rows) {
    for (const [kind, hash] of [["email", row.email_hash], ["phone", row.phone_hash]]) {
      if (hash === null) continue;
      const key = kind + ":" + hash;
      if (contactOwners.has(key)) {
        throw new Error("Guardian contact evidence maps to multiple guardian records and requires reconciliation");
      }
      contactOwners.set(key, row.source_ref);
    }
  }
  return rows.sort((a, b) => a.source_ref.localeCompare(b.source_ref));
}

function normalizeStudents(payload, plan, householdRefs, pseudonymizationKey) {
  const expected = plan.students.map((row) => String(row.source_ref));
  const inputRows = array(payload.students, "payload.students");
  const inputRefs = inputRows.map((row, index) =>
    nonEmpty(row?.source_ref, `students[${index}].source_ref`, 128)
  );
  if (new Set(inputRefs).size !== inputRefs.length) {
    throw new Error("students contains duplicate source_ref");
  }
  exactCoverage(expected, inputRefs, "Student");
  const rows = inputRows.map((row, index) => {
    const sourceRef = nonEmpty(row?.source_ref, `students[${index}].source_ref`, 128);
    const householdRef = nonEmpty(row?.household_source_ref, `students[${index}].household_source_ref`, 128);
    if (!householdRefs.has(householdRef)) throw new Error(`students[${index}] references an unknown household`);
    const givenName = nonEmpty(row?.given_name, `students[${index}].given_name`, 100);
    const middleName = nullableString(row?.middle_name, `students[${index}].middle_name`, 100);
    const familyName = nullableString(row?.family_name, `students[${index}].family_name`, 100);
    const dateOfBirth = validDate(row?.date_of_birth, `students[${index}].date_of_birth`, true);
    const admittedOn = validDate(row?.admitted_on, `students[${index}].admitted_on`);
    if (dateOfBirth !== null && dateOfBirth >= localTodayIso()) {
      throw new Error(`students[${index}].date_of_birth must be before today`);
    }
    const status = nonEmpty(row?.status ?? "active", `students[${index}].status`, 24);
    if (!SUPPORTED_STUDENT_STATUSES.has(status)) {
      throw new Error(`students[${index}].status must be one of active, withdrawn, graduated, inactive`);
    }
    if (dateOfBirth !== null && admittedOn <= dateOfBirth) {
      throw new Error(`students[${index}].admitted_on must be after date_of_birth`);
    }
    const email = normalizeEmail(row?.email, `students[${index}].email`);
    const phone = normalizePhone(row?.phone, `students[${index}].phone`);
    const normalizedName = [givenName, middleName, familyName]
      .filter(Boolean).join(" ").trim().replace(/\s+/g, " ").toLowerCase();
    const approvedStudent = plan.students.find((candidate) => String(candidate.source_ref) === sourceRef);
    const projectedStudentNumberHash = approvedStudent?.student_number_hash;
    if (
      typeof projectedStudentNumberHash !== "string" ||
      !HASH_PATTERN.test(projectedStudentNumberHash) ||
      !hashEquals(projectedStudentNumberHash, pseudonym(pseudonymizationKey, "student-number", row?.student_number))
    ) {
      throw new Error(`Student ${sourceRef} direct identity does not match its approved pseudonymous student-number binding`);
    }
    const identityMaterial = [plan.target_context.tenant_id, plan.target_context.institution_id, normalizedName, dateOfBirth ?? ""].join("|");
    return {
      source_ref: sourceRef,
      household_source_ref: householdRef,
      student_number: nonEmpty(row?.student_number, `students[${index}].student_number`, 80),
      given_name: givenName,
      middle_name: middleName,
      family_name: familyName,
      date_of_birth: dateOfBirth,
      gender: nullableString(row?.gender, `students[${index}].gender`, 40),
      email,
      email_hash: email === null ? null : sha256(email),
      phone,
      phone_hash: phone === null ? null : sha256(phone),
      student_identity_hash: sha256(identityMaterial),
      admitted_on: admittedOn,
      status,
    };
  });
  const bySource = mapUnique(rows, "source_ref", "students");
  exactCoverage(expected, [...bySource.keys()], "Student");
  const studentNumbers = new Set();
  const identityHashes = new Set();
  for (const row of rows) {
    if (studentNumbers.has(row.student_number)) throw new Error(`student_number must be unique: ${row.student_number}`);
    if (identityHashes.has(row.student_identity_hash)) throw new Error("student identity collision requires reconciliation");
    studentNumbers.add(row.student_number);
    identityHashes.add(row.student_identity_hash);
  }
  return rows.sort((a, b) => a.source_ref.localeCompare(b.source_ref));
}

function normalizeLinks(payload, studentsByRef, guardiansByRef) {
  const rows = array(payload.student_guardians, "payload.student_guardians").map((row, index) => {
    const student = nonEmpty(row?.student_source_ref, `student_guardians[${index}].student_source_ref`, 128);
    const guardian = nonEmpty(row?.guardian_source_ref, `student_guardians[${index}].guardian_source_ref`, 128);
    const studentRow = studentsByRef.get(student);
    const guardianRow = guardiansByRef.get(guardian);
    if (!studentRow || !guardianRow) {
      throw new Error(`student_guardians[${index}] references an unknown student or guardian`);
    }
    if (studentRow.household_source_ref !== guardianRow.household_source_ref) {
      throw new Error(`student_guardians[${index}] crosses household boundaries`);
    }
    return {
      student_source_ref: student,
      guardian_source_ref: guardian,
      relationship: nonEmpty(row?.relationship, `student_guardians[${index}].relationship`, 60),
      is_primary: optionalBoolean(row?.is_primary, `student_guardians[${index}].is_primary`, false),
      has_financial_responsibility: optionalBoolean(
        row?.has_financial_responsibility,
        `student_guardians[${index}].has_financial_responsibility`,
        true,
      ),
      can_pick_up: optionalBoolean(row?.can_pick_up, `student_guardians[${index}].can_pick_up`, true),
    };
  });
  const seen = new Set();
  const primaryCounts = new Map();
  for (const row of rows) {
    const key = row.student_source_ref + ":" + row.guardian_source_ref;
    if (seen.has(key)) throw new Error("student_guardians contains a duplicate student/guardian pair");
    seen.add(key);
    if (row.is_primary) primaryCounts.set(row.student_source_ref, (primaryCounts.get(row.student_source_ref) ?? 0) + 1);
  }
  for (const student of studentsByRef.keys()) {
    if ((primaryCounts.get(student) ?? 0) !== 1) throw new Error(`Student ${student} must have exactly one primary guardian`);
  }
  return rows.sort((a, b) =>
    a.student_source_ref.localeCompare(b.student_source_ref) ||
    a.guardian_source_ref.localeCompare(b.guardian_source_ref)
  );
}

function normalizeEnrollments(payload, plan, studentRefs) {
  const approved = mapUnique(plan.enrollments, "source_ref", "plan.enrollments");
  const sessionsByCode = new Map(
    plan.sessions.map((row, index) => {
      const target = row?.target;
      const code = nonEmpty(target?.code, `plan.sessions[${index}].target.code`, 80);
      const startsOn = validDate(target?.starts_on, `plan.sessions[${index}].target.starts_on`);
      const endsOn = validDate(target?.ends_on, `plan.sessions[${index}].target.ends_on`);
      if (endsOn < startsOn) throw new Error(`plan.sessions[${index}] has an invalid date range`);
      return [code, { starts_on: startsOn, ends_on: endsOn }];
    }),
  );
  const rows = array(payload.enrollments, "payload.enrollments").map((row, index) => {
    const sourceRef = nonEmpty(row?.source_ref, `enrollments[${index}].source_ref`, 128);
    const approvedRow = approved.get(sourceRef);
    if (!approvedRow) throw new Error(`Enrollment ${sourceRef} is not present in the approved plan`);
    const studentRef = nonEmpty(row?.student_source_ref, `enrollments[${index}].student_source_ref`, 128);
    if (!studentRefs.has(studentRef) || studentRef !== String(approvedRow.student_source_ref)) {
      throw new Error(`Enrollment ${sourceRef} student reference drifted from the approved plan`);
    }
    const status = nonEmpty(row?.status ?? approvedRow.status, `enrollments[${index}].status`, 24);
    if (status !== approvedRow.status) throw new Error(`Enrollment ${sourceRef} status drifted from the approved plan`);
    const session = sessionsByCode.get(approvedRow.target_session_code);
    if (!session) throw new Error(`Enrollment ${sourceRef} references an approved session code that is missing from the plan`);
    const normalized = {
      source_ref: sourceRef,
      student_source_ref: studentRef,
      target_session_code: approvedRow.target_session_code,
      target_section_key: approvedRow.target_section_key,
      roll_number: nullableString(row?.roll_number, `enrollments[${index}].roll_number`, 60),
      status,
      started_on: validDate(row?.started_on, `enrollments[${index}].started_on`),
      ended_on: validDate(row?.ended_on, `enrollments[${index}].ended_on`, true),
    };
    if (normalized.ended_on !== null && normalized.ended_on < normalized.started_on) {
      throw new Error(`enrollments[${index}].ended_on cannot be earlier than started_on`);
    }
    if (status === "active" && normalized.ended_on !== null) {
      throw new Error(`enrollments[${index}].ended_on must be null for an active enrollment`);
    }
    if (normalized.started_on < session.starts_on || normalized.started_on > session.ends_on) {
      throw new Error(`enrollments[${index}].started_on must fall within the approved academic session`);
    }
    if (
      normalized.ended_on !== null &&
      (normalized.ended_on < session.starts_on || normalized.ended_on > session.ends_on)
    ) {
      throw new Error(`enrollments[${index}].ended_on must fall within the approved academic session`);
    }
    return normalized;
  });
  const bySource = mapUnique(rows, "source_ref", "enrollments");
  exactCoverage([...approved.keys()], [...bySource.keys()], "Enrollment");

  const activeStudentSessions = new Set();
  const activeRollNumbers = new Set();
  for (const row of rows) {
    if (row.status !== "active" || row.ended_on !== null) continue;

    const studentSessionKey = `${row.student_source_ref}\u0000${row.target_session_code}`;
    if (activeStudentSessions.has(studentSessionKey)) {
      throw new Error("Active enrollment student/session collision requires reconciliation");
    }
    activeStudentSessions.add(studentSessionKey);

    if (row.roll_number !== null) {
      const rollKey = `${row.target_session_code}\u0000${row.target_section_key}\u0000${row.roll_number}`;
      if (activeRollNumbers.has(rollKey)) {
        throw new Error("Active enrollment roll-number collision requires reconciliation");
      }
      activeRollNumbers.add(rollKey);
    }
  }

  return rows.sort((a, b) => a.source_ref.localeCompare(b.source_ref));
}

export function sealSisPiiBundle(plan, payload, pseudonymizationKey) {
  validatePlan(plan);
  const key = requirePseudonymizationKey(pseudonymizationKey);
  if (payload?.schema_version !== 1 || payload?.source_system !== "smart_school_7_2") {
    throw new Error("Privileged SIS PII payload schema_version 1 for smart_school_7_2 is required");
  }
  if (payload.source_sha256 !== plan.source_sha256) throw new Error("PII payload source fingerprint does not match the approved plan");
  if (payload.plan_checksum !== plan.plan_checksum) throw new Error("PII payload is not bound to the approved plan checksum");

  const households = normalizeHouseholds(payload);
  const householdRefs = new Set(households.map((row) => row.source_ref));
  const guardians = normalizeGuardians(payload, householdRefs);
  const students = normalizeStudents(payload, plan, householdRefs, key);
  const studentsByRef = new Map(students.map((row) => [row.source_ref, row]));
  const guardiansByRef = new Map(guardians.map((row) => [row.source_ref, row]));
  const studentGuardians = normalizeLinks(payload, studentsByRef, guardiansByRef);
  const linkedGuardianRefs = new Set(studentGuardians.map((row) => row.guardian_source_ref));
  for (const guardian of guardians) {
    if (!linkedGuardianRefs.has(guardian.source_ref)) {
      throw new Error(`Guardian ${guardian.source_ref} is not linked to any approved student`);
    }
  }
  const usedHouseholdRefs = new Set(students.map((row) => row.household_source_ref));
  for (const household of households) {
    if (!usedHouseholdRefs.has(household.source_ref)) {
      throw new Error(`Household ${household.source_ref} is not linked to any approved student`);
    }
  }
  const enrollments = normalizeEnrollments(payload, plan, new Set(studentsByRef.keys()));
  const activeEnrollmentStudentRefs = new Set(
    enrollments.filter((row) => row.status === "active").map((row) => row.student_source_ref),
  );
  for (const student of students) {
    const studentEnrollments = enrollments.filter((row) => row.student_source_ref === student.source_ref);
    const hasActiveEnrollment = activeEnrollmentStudentRefs.has(student.source_ref);

    if (hasActiveEnrollment && student.status !== "active") {
      throw new Error(`Student ${student.source_ref} must be active while an approved active enrollment exists`);
    }
    if (student.status === "active" && !hasActiveEnrollment) {
      throw new Error(`Student ${student.source_ref} is active but has no approved active enrollment`);
    }

    const earliestEnrollmentStart = studentEnrollments
      .map((row) => row.started_on)
      .sort()[0] ?? null;
    if (earliestEnrollmentStart !== null && student.admitted_on > earliestEnrollmentStart) {
      throw new Error(`Student ${student.source_ref} admitted_on cannot be later than the earliest enrollment start`);
    }

    const unclosedHistorical = studentEnrollments.find((row) =>
      row.status !== "active" && row.ended_on === null
    );
    if (unclosedHistorical) {
      throw new Error(
        `Student ${student.source_ref} has historical enrollment ${unclosedHistorical.source_ref} without ended_on`,
      );
    }

    if (student.status === "withdrawn" || student.status === "graduated") {
      const hasClosedPriorEnrollment = studentEnrollments.some((row) =>
        row.status !== "active" &&
        row.ended_on !== null
      );
      if (!hasClosedPriorEnrollment) {
        throw new Error(
          `Student ${student.source_ref} is ${student.status} but has no closed prior enrollment`,
        );
      }
    }
  }

  const core = {
    bundle_version: "sis-pii-bundle-v1",
    source_system: "smart_school_7_2",
    source_sha256: plan.source_sha256,
    projection_checksum: plan.projection_checksum,
    mapping_checksum: plan.mapping_checksum,
    plan_checksum: plan.plan_checksum,
    target_context: plan.target_context,
    contains_direct_identifiers: true,
    handling_classification: "restricted-production-pii",
    households,
    guardians,
    students,
    student_guardians: studentGuardians,
    enrollments,
    control_totals: {
      households: households.length,
      guardians: guardians.length,
      students: students.length,
      student_guardian_links: studentGuardians.length,
      enrollments: enrollments.length,
    },
  };

  return { ...core, bundle_checksum: sha256(core) };
}

async function main() {
  const [planPath, payloadPath, outputPath] = process.argv.slice(2);
  if (!planPath || !payloadPath || !outputPath) {
    throw new Error("Usage: node tools/legacy-migration/seal_sis_pii_bundle.mjs <approved-plan.json> <secure-pii-payload.json> <sealed-bundle.json>");
  }
  const plan = JSON.parse(await readFile(planPath, "utf8"));
  const payload = JSON.parse(await readFile(payloadPath, "utf8"));
  const bundle = sealSisPiiBundle(plan, payload, process.env.SMART_SCHOOL_PSEUDONYMIZATION_KEY);
  const temporaryPath = outputPath + "." + randomUUID() + ".tmp";
  try {
    await writeFile(temporaryPath, JSON.stringify(bundle, null, 2) + "\n", {
      encoding: "utf8",
      mode: 0o600,
      flag: "wx",
    });
    await chmod(temporaryPath, 0o600);
    await rename(temporaryPath, outputPath);
    await chmod(outputPath, 0o600);
  } finally {
    await rm(temporaryPath, { force: true });
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  await main();
}
