import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

function requireArray(value, name) {
  if (!Array.isArray(value)) throw new Error(name + " must be an array");
  return value;
}

function requireString(value, name) {
  if (typeof value !== "string" || value.trim() === "") {
    throw new Error(name + " must be a non-empty string");
  }
  return value.trim();
}

export function buildSisImportMappingDraft(projection) {
  if (projection?.projection_metadata?.contains_direct_identifiers !== false) {
    throw new Error("Mapping drafts require a privacy-safe SIS projection");
  }

  const sessions = requireArray(projection.sessions, "projection.sessions");
  const classes = requireArray(projection.classes, "projection.classes");
  const sections = requireArray(projection.sections, "projection.sections");
  const classSections = requireArray(
    projection.class_sections,
    "projection.class_sections",
  );

  const classById = new Map(
    classes.map((row) => [
      requireString(row.id, "class.id"),
      requireString(row.label, "class.label"),
    ]),
  );
  const sectionById = new Map(
    sections.map((row) => [
      requireString(row.id, "section.id"),
      requireString(row.label, "section.label"),
    ]),
  );

  const linkedSectionRefs = new Set(
    classSections.map((row) => requireString(row.section_id, "class_section.section_id")),
  );

  return {
    schema_version: 1,
    source_sha256: requireString(
      projection.projection_metadata.source_sha256,
      "projection_metadata.source_sha256",
    ),
    target_context: {
      tenant_id: "",
      institution_id: "",
      campus_id: "",
    },
    academic_program: {
      code: "",
      name: "",
      kind: "school",
      status: "active",
    },
    sessions: sessions.map((row) => ({
      source_ref: requireString(row.id, "session.id"),
      source_label: requireString(row.label, "session.label"),
      source_derived_dates: {
        starts_on: requireString(row.starts_on, "session.starts_on"),
        ends_on: requireString(row.ends_on, "session.ends_on"),
      },
      target: {
        code: requireString(row.label, "session.label"),
        name: requireString(row.label, "session.label"),
        starts_on: requireString(row.starts_on, "session.starts_on"),
        ends_on: requireString(row.ends_on, "session.ends_on"),
        status: "active",
        is_current:
          String(row.id) ===
          String(projection.projection_metadata.current_session_ref),
      },
    })),
    classes: classes.map((row) => ({
      source_ref: requireString(row.id, "class.id"),
      source_label: requireString(row.label, "class.label"),
      target: {
        code: "",
        name: requireString(row.label, "class.label"),
        sequence: null,
        status: "active",
      },
    })),
    class_sections: classSections.map((row) => {
      const classId = requireString(row.class_id, "class_section.class_id");
      const sectionId = requireString(row.section_id, "class_section.section_id");
      const classLabel = classById.get(classId);
      const sectionLabel = sectionById.get(sectionId);
      if (!classLabel || !sectionLabel) {
        throw new Error("Class-section draft contains an orphan class or section reference");
      }
      return {
        source_ref: requireString(row.id, "class_section.id"),
        source_class_ref: classId,
        source_class_label: classLabel,
        source_section_ref: sectionId,
        source_section_label: sectionLabel,
        target: {
          code: "",
          name: sectionLabel,
          capacity: null,
          status: "active",
        },
      };
    }),
    ignored_section_refs: sections
      .map((row) => requireString(row.id, "section.id"))
      .filter((ref) => !linkedSectionRefs.has(ref))
      .sort(),
    review_required: [
      "target_context tenant/institution/campus UUIDs",
      "academic_program code and name",
      "class target codes and progression sequence",
      "class-section target codes and optional capacities",
      "source-derived session dates must be confirmed against the institution calendar",
    ],
    contains_direct_identifiers: false,
  };
}

async function main() {
  const [projectionPath, outputPath] = process.argv.slice(2);
  if (!projectionPath || !outputPath) {
    throw new Error(
      "Usage: node tools/legacy-migration/build_sis_mapping_draft.mjs <pseudonymous-projection.json> <mapping-draft.json>",
    );
  }
  const projection = JSON.parse(await readFile(projectionPath, "utf8"));
  const draft = buildSisImportMappingDraft(projection);
  await writeFile(outputPath, JSON.stringify(draft, null, 2) + "\n", {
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
