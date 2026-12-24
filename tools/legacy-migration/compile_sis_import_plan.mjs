import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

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

function sha256(value) {
  return createHash("sha256").update(canonicalJson(value)).digest("hex");
}

function requireArray(value, name) {
  if (!Array.isArray(value)) throw new Error(name + " must be an array");
  return value;
}

function requireNonEmptyString(value, name, max = 180) {
  if (typeof value !== "string" || value.trim() === "" || value.length > max) {
    throw new Error(name + " must be a non-empty string no longer than " + max + " characters");
  }
  return value.trim();
}

function requireUuid(value, name) {
  if (typeof value !== "string" || !UUID_PATTERN.test(value)) {
    throw new Error(name + " must be a UUID");
  }
  return value.toLowerCase();
}

function requireDate(value, name) {
  if (typeof value !== "string" || !DATE_PATTERN.test(value) || Number.isNaN(Date.parse(value + "T00:00:00Z"))) {
    throw new Error(name + " must be an ISO date");
  }
  return value;
}

function mapByUnique(rows, field, name) {
  const mapped = new Map();
  for (const row of rows) {
    const key = requireNonEmptyString(row?.[field], name + "." + field, 128);
    if (mapped.has(key)) throw new Error(name + " contains duplicate " + field + ": " + key);
    mapped.set(key, row);
  }
  return mapped;
}

function requireExactCoverage(sourceRefs, mappings, label) {
  const source = new Set(sourceRefs);
  const mapped = new Set(mappings.keys());
  const missing = [...source].filter((ref) => !mapped.has(ref)).sort();
  const extra = [...mapped].filter((ref) => !source.has(ref)).sort();
  if (missing.length || extra.length) {
    throw new Error(
      label + " mapping coverage mismatch; missing=" + missing.length + ", extra=" + extra.length,
    );
  }
}

function requireUniqueValues(rows, getter, label) {
  const seen = new Set();
  for (const row of rows) {
    const value = getter(row);
    if (seen.has(value)) throw new Error(label + " must be unique: " + value);
    seen.add(value);
  }
}

function requireProjection(projection) {
  if (projection?.projection_metadata?.contains_direct_identifiers !== false) {
    throw new Error("SIS projection must explicitly contain no direct identifiers");
  }
  if (projection?.projection_metadata?.source_system !== "smart_school_7_2") {
    throw new Error("SIS projection source_system must be smart_school_7_2");
  }
  if (!/^[a-f0-9]{64}$/.test(String(projection?.projection_metadata?.source_sha256 ?? ""))) {
    throw new Error("SIS projection must contain the raw source SHA-256 fingerprint");
  }
  for (const collection of [
    "sessions",
    "classes",
    "sections",
    "class_sections",
    "students",
    "student_sessions",
  ]) {
    requireArray(projection?.[collection], "projection." + collection);
  }
}

function requireMappingHeader(projection, mapping) {
  if (mapping?.schema_version !== 1) {
    throw new Error("SIS import mapping schema_version must be 1");
  }
  if (mapping?.source_sha256 !== projection.projection_metadata.source_sha256) {
    throw new Error("SIS import mapping is not bound to this Smart School source fingerprint");
  }
  const context = mapping?.target_context ?? {};
  return {
    tenant_id: requireUuid(context.tenant_id, "target_context.tenant_id"),
    institution_id: requireUuid(context.institution_id, "target_context.institution_id"),
    campus_id: requireUuid(context.campus_id, "target_context.campus_id"),
  };
}

function compileSessions(projection, mapping) {
  const entries = requireArray(mapping.sessions, "mapping.sessions");
  const bySource = mapByUnique(entries, "source_ref", "mapping.sessions");
  requireExactCoverage(
    projection.sessions.map((row) => String(row.id)),
    bySource,
    "Session",
  );

  const compiled = [...bySource.values()].map((row) => {
    const target = row.target ?? {};
    const startsOn = requireDate(target.starts_on, "session.target.starts_on");
    const endsOn = requireDate(target.ends_on, "session.target.ends_on");
    if (startsOn >= endsOn) throw new Error("Session starts_on must be before ends_on");
    return {
      source_ref: row.source_ref,
      target: {
        code: requireNonEmptyString(target.code, "session.target.code", 40),
        name: requireNonEmptyString(target.name, "session.target.name", 120),
        starts_on: startsOn,
        ends_on: endsOn,
        status: requireNonEmptyString(target.status ?? "active", "session.target.status", 24),
        is_current: target.is_current === true,
      },
    };
  }).sort((a, b) => a.source_ref.localeCompare(b.source_ref));

  requireUniqueValues(compiled, (row) => row.target.code, "Session target code");
  const current = compiled.filter((row) => row.target.is_current);
  if (current.length !== 1) throw new Error("Exactly one target session must be current");
  if (current[0].source_ref !== projection.projection_metadata.current_session_ref) {
    throw new Error("Target current session must map the Smart School configured current session");
  }
  return compiled;
}

function compileProgram(mapping) {
  const program = mapping.academic_program ?? {};
  return {
    code: requireNonEmptyString(program.code, "academic_program.code", 40),
    name: requireNonEmptyString(program.name, "academic_program.name", 140),
    kind: requireNonEmptyString(program.kind ?? "school", "academic_program.kind", 40),
    status: requireNonEmptyString(program.status ?? "active", "academic_program.status", 24),
  };
}

function compileClasses(projection, mapping) {
  const entries = requireArray(mapping.classes, "mapping.classes");
  const bySource = mapByUnique(entries, "source_ref", "mapping.classes");
  requireExactCoverage(
    projection.classes.map((row) => String(row.id)),
    bySource,
    "Class",
  );
  const compiled = [...bySource.values()].map((row) => {
    const target = row.target ?? {};
    const sequence = Number(target.sequence);
    if (!Number.isSafeInteger(sequence) || sequence < 1 || sequence > 65535) {
      throw new Error("Class target sequence must be an integer between 1 and 65535");
    }
    return {
      source_ref: row.source_ref,
      target: {
        code: requireNonEmptyString(target.code, "class.target.code", 40),
        name: requireNonEmptyString(target.name, "class.target.name", 120),
        sequence,
        status: requireNonEmptyString(target.status ?? "active", "class.target.status", 24),
      },
    };
  }).sort((a, b) => a.target.sequence - b.target.sequence || a.source_ref.localeCompare(b.source_ref));

  requireUniqueValues(compiled, (row) => row.target.code, "Class target code");
  requireUniqueValues(compiled, (row) => row.target.sequence, "Class progression sequence");
  return compiled;
}

function compileSections(projection, mapping, classes) {
  const entries = requireArray(mapping.class_sections, "mapping.class_sections");
  const bySource = mapByUnique(entries, "source_ref", "mapping.class_sections");
  requireExactCoverage(
    projection.class_sections.map((row) => String(row.id)),
    bySource,
    "Class-section",
  );

  const sourceClassSectionById = new Map(
    projection.class_sections.map((row) => [String(row.id), row]),
  );
  const classBySource = new Map(classes.map((row) => [row.source_ref, row]));

  const compiled = [...bySource.values()].map((row) => {
    const source = sourceClassSectionById.get(row.source_ref);
    const sourceClassRef = String(source.class_id);
    const sourceSectionRef = String(source.section_id);
    const targetClass = classBySource.get(sourceClassRef);
    if (!targetClass) throw new Error("Class-section references an unmapped class");

    const target = row.target ?? {};
    const capacity = target.capacity === null || target.capacity === undefined
      ? null
      : Number(target.capacity);
    if (capacity !== null && (!Number.isSafeInteger(capacity) || capacity < 1 || capacity > 65535)) {
      throw new Error("Section capacity must be null or an integer between 1 and 65535");
    }

    return {
      source_ref: row.source_ref,
      source_class_ref: sourceClassRef,
      source_section_ref: sourceSectionRef,
      target_class_code: targetClass.target.code,
      target: {
        code: requireNonEmptyString(target.code, "class_section.target.code", 40),
        name: requireNonEmptyString(target.name, "class_section.target.name", 120),
        capacity,
        status: requireNonEmptyString(target.status ?? "active", "class_section.target.status", 24),
      },
    };
  }).sort((a, b) =>
    a.target_class_code.localeCompare(b.target_class_code) ||
    a.target.code.localeCompare(b.target.code) ||
    a.source_ref.localeCompare(b.source_ref)
  );

  requireUniqueValues(
    compiled,
    (row) => row.target_class_code + ":" + row.target.code,
    "Target class-section code",
  );

  const linkedSectionRefs = new Set(
    projection.class_sections.map((row) => String(row.section_id)),
  );
  const actuallyUnused = projection.sections
    .map((row) => String(row.id))
    .filter((ref) => !linkedSectionRefs.has(ref))
    .sort();
  const ignored = requireArray(mapping.ignored_section_refs ?? [], "mapping.ignored_section_refs")
    .map((value) => requireNonEmptyString(value, "ignored_section_refs[]", 128))
    .sort();

  if (new Set(ignored).size !== ignored.length) {
    throw new Error("ignored_section_refs contains duplicates");
  }
  if (
    actuallyUnused.length !== ignored.length ||
    actuallyUnused.some((value, index) => value !== ignored[index])
  ) {
    throw new Error(
      "ignored_section_refs must exactly cover standalone legacy sections not referenced by class_sections",
    );
  }

  return { compiled, ignored };
}

function compileStudents(projection) {
  return [...projection.students]
    .map((row) => ({
      source_ref: requireNonEmptyString(row.id, "student.id", 128),
      student_number_hash: requireNonEmptyString(
        row.student_number,
        "student.student_number",
        128,
      ),
    }))
    .sort((a, b) => a.source_ref.localeCompare(b.source_ref));
}

function compileEnrollments(projection, sessions, sections) {
  const sessionBySource = new Map(
    sessions.map((row) => [row.source_ref, row.target.code]),
  );
  const sectionByPair = new Map(
    sections.map((row) => [
      row.source_class_ref + ":" + row.source_section_ref,
      row.target_class_code + ":" + row.target.code,
    ]),
  );

  return [...projection.student_sessions]
    .map((row) => {
      const sessionCode = sessionBySource.get(String(row.session_id));
      const sectionKey = sectionByPair.get(
        String(row.class_id) + ":" + String(row.section_id),
      );
      if (!sessionCode || !sectionKey) {
        throw new Error("Enrollment references an unmapped session or class-section");
      }
      if (!["active", "historical"].includes(row.status)) {
        throw new Error("Enrollment status must be active or historical");
      }
      return {
        source_ref: requireNonEmptyString(row.id, "student_session.id", 128),
        student_source_ref: requireNonEmptyString(row.student_id, "student_session.student_id", 128),
        source_session_ref: String(row.session_id),
        target_session_code: sessionCode,
        source_class_ref: String(row.class_id),
        source_section_ref: String(row.section_id),
        target_section_key: sectionKey,
        status: row.status,
      };
    })
    .sort((a, b) => a.source_ref.localeCompare(b.source_ref));
}

export function compileSisImportPlan(projection, mapping) {
  requireProjection(projection);
  const targetContext = requireMappingHeader(projection, mapping);
  const academicProgram = compileProgram(mapping);
  const sessions = compileSessions(projection, mapping);
  const classes = compileClasses(projection, mapping);
  const { compiled: sections, ignored } = compileSections(
    projection,
    mapping,
    classes,
  );
  const students = compileStudents(projection);
  const enrollments = compileEnrollments(projection, sessions, sections);

  const planCore = {
    plan_version: "sis-import-plan-v1",
    source_system: "smart_school_7_2",
    source_sha256: projection.projection_metadata.source_sha256,
    projection_checksum: sha256(projection),
    mapping_checksum: sha256(mapping),
    contains_direct_identifiers: false,
    target_context: targetContext,
    academic_program: academicProgram,
    sessions,
    classes,
    academic_sections: sections,
    ignored_source_sections: ignored,
    students,
    enrollments,
    control_totals: {
      source_sessions: projection.sessions.length,
      planned_sessions: sessions.length,
      source_classes: projection.classes.length,
      planned_classes: classes.length,
      source_class_sections: projection.class_sections.length,
      planned_academic_sections: sections.length,
      ignored_standalone_sections: ignored.length,
      source_students: projection.students.length,
      planned_students: students.length,
      source_enrollments: projection.student_sessions.length,
      planned_enrollments: enrollments.length,
    },
    structural_plan_valid: true,
    requires_privileged_pii_execution: true,
  };

  return {
    ...planCore,
    plan_checksum: sha256(planCore),
  };
}

async function main() {
  const [projectionPath, mappingPath, outputPath] = process.argv.slice(2);
  if (!projectionPath || !mappingPath || !outputPath) {
    throw new Error(
      "Usage: node tools/legacy-migration/compile_sis_import_plan.mjs <pseudonymous-projection.json> <approved-mapping.json> <plan.json>",
    );
  }
  const projection = JSON.parse(await readFile(projectionPath, "utf8"));
  const mapping = JSON.parse(await readFile(mappingPath, "utf8"));
  const plan = compileSisImportPlan(projection, mapping);
  await writeFile(outputPath, JSON.stringify(plan, null, 2) + "\n", {
    encoding: "utf8",
    mode: 0o600,
  });
}

if (
  process.argv[1] &&
  import.meta.url === pathToFileURL(process.argv[1]).href
) {
  await main();
}
