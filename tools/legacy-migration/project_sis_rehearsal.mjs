import { createHash, createHmac } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const targetTables = new Set([
  "sessions",
  "classes",
  "sections",
  "class_sections",
  "students",
  "student_session",
  "sch_settings",
]);

const requiredColumns = {
  sessions: ["id", "session"],
  classes: ["id", "class"],
  sections: ["id", "section"],
  class_sections: ["id", "class_id", "section_id"],
  students: ["id", "admission_no", "is_active"],
  student_session: [
    "id",
    "session_id",
    "student_id",
    "class_id",
    "section_id",
    "is_leave",
    "is_alumni",
  ],
  sch_settings: ["session_id", "start_month"],
};

function mysqlUnescape(value) {
  return value.replace(/\\([0btnrZ'"\\\\])/g, (_, code) => ({
    0: "\0",
    b: "\b",
    t: "\t",
    n: "\n",
    r: "\r",
    Z: "\x1a",
    "'": "'",
    '"': '"',
    "\\": "\\",
  }[code] ?? code));
}

function parseTupleValues(input) {
  const rows = [];
  let fields = [];
  let field = "";
  let depth = 0;
  let quoted = false;
  let escape = false;
  let fieldWasQuoted = false;

  const pushField = () => {
    const normalized = fieldWasQuoted ? field : field.trim();
    fields.push(
      !fieldWasQuoted && normalized.toUpperCase() === "NULL"
        ? null
        : fieldWasQuoted
          ? mysqlUnescape(normalized)
          : normalized,
    );
    field = "";
    fieldWasQuoted = false;
  };

  for (let index = 0; index < input.length; index += 1) {
    const char = input[index];
    if (quoted) {
      if (escape) {
        field += "\\" + char;
        escape = false;
      } else if (char === "\\") {
        escape = true;
      } else if (char === "'") {
        quoted = false;
      } else {
        field += char;
      }
      continue;
    }

    if (char === "'") {
      if (field.trim() === "") field = "";
      quoted = true;
      fieldWasQuoted = true;
      continue;
    }
    if (char === "(") {
      if (depth === 0) {
        fields = [];
        field = "";
        fieldWasQuoted = false;
      } else {
        field += char;
      }
      depth += 1;
      continue;
    }
    if (char === ")") {
      depth -= 1;
      if (depth === 0) {
        pushField();
        rows.push(fields);
      } else if (depth > 0) {
        field += char;
      }
      continue;
    }
    if (char === "," && depth === 1) {
      pushField();
      continue;
    }
    if (depth >= 1) field += char;
  }

  if (quoted || depth !== 0) {
    throw new Error("Malformed INSERT tuple data in Smart School SQL dump");
  }
  return rows;
}

function findStatementEnd(sql, start) {
  let quoted = false;
  let escape = false;
  for (let index = start; index < sql.length; index += 1) {
    const char = sql[index];
    if (quoted) {
      if (escape) {
        escape = false;
      } else if (char === "\\") {
        escape = true;
      } else if (char === "'") {
        quoted = false;
      }
      continue;
    }
    if (char === "'") {
      quoted = true;
    } else if (char === ";") {
      return index;
    }
  }
  throw new Error("Unterminated INSERT statement in Smart School SQL dump");
}

function parseTargetRows(sql) {
  const tables = Object.fromEntries([...targetTables].map((table) => [table, []]));
  const insertPattern = /^INSERT INTO `([^`]+)` \(([^\n]+)\) VALUES\s*/gm;
  let match;

  while ((match = insertPattern.exec(sql)) !== null) {
    const table = match[1];
    const valueStart = insertPattern.lastIndex;
    const statementEnd = findStatementEnd(sql, valueStart);

    if (targetTables.has(table)) {
      const columns = match[2]
        .split(",")
        .map((column) => column.trim().replace(/^`|`$/g, ""));

      for (const required of requiredColumns[table]) {
        if (!columns.includes(required)) {
          throw new Error(
            "Smart School table " + table + " is missing required column " + required,
          );
        }
      }

      for (const values of parseTupleValues(sql.slice(valueStart, statementEnd))) {
        if (values.length !== columns.length) {
          throw new Error(
            "Smart School table " + table + " row has " + values.length +
              " values for " + columns.length + " columns",
          );
        }
        tables[table].push(
          Object.fromEntries(
            columns.map((column, index) => [column, values[index]]),
          ),
        );
      }
    }

    insertPattern.lastIndex = statementEnd + 1;
  }

  return tables;
}

function requirePseudonymizationKey(key) {
  if (typeof key !== "string" || key.length < 32) {
    throw new Error(
      "SMART_SCHOOL_PSEUDONYMIZATION_KEY must be at least 32 characters and must not be committed to source control",
    );
  }
}

function pseudonym(key, namespace, value) {
  if (value === null || value === undefined || value === "") return "";
  return createHmac("sha256", key)
    .update(namespace + "\u0000" + String(value))
    .digest("hex");
}

function zeroFlag(value) {
  return (
    value === null ||
    value === undefined ||
    value === "" ||
    String(value) === "0"
  );
}

function sessionYearRange(label, startMonth) {
  const match = /^(\d{4})-(\d{2}|\d{4})$/.exec(String(label).trim());
  if (!match) {
    throw new Error("Smart School session label cannot be converted to an academic-year range: " + label);
  }
  const startYear = Number(match[1]);
  const endYear = match[2].length === 2
    ? Number(String(startYear).slice(0, 2) + match[2])
    : Number(match[2]);
  if (endYear !== startYear + 1) {
    throw new Error("Smart School session label must span exactly one year: " + label);
  }
  const endMonth = startMonth === 1 ? 12 : startMonth - 1;
  const endDate = new Date(Date.UTC(endYear, endMonth, 0));
  return {
    starts_on: String(startYear).padStart(4, "0") + "-" + String(startMonth).padStart(2, "0") + "-01",
    ends_on:
      String(endDate.getUTCFullYear()).padStart(4, "0") + "-" +
      String(endDate.getUTCMonth() + 1).padStart(2, "0") + "-" +
      String(endDate.getUTCDate()).padStart(2, "0"),
  };
}

export function projectSisRehearsalSql(sql, key) {
  requirePseudonymizationKey(key);

  if (!/^-- phpMyAdmin SQL Dump/m.test(sql)) {
    throw new Error("Expected a phpMyAdmin Smart School SQL dump");
  }

  const tables = parseTargetRows(sql);
  for (const table of targetTables) {
    if (tables[table].length === 0) {
      throw new Error(
        "Smart School SQL dump has no rows for required table " + table,
      );
    }
  }

  const currentSessionIds = new Set(
    tables.sch_settings
      .map((row) => String(row.session_id ?? ""))
      .filter(Boolean),
  );
  if (currentSessionIds.size !== 1) {
    throw new Error(
      "Expected exactly one configured current Smart School session, found " +
        currentSessionIds.size,
    );
  }

  const [currentSessionId] = currentSessionIds;
  const startMonths = new Set(
    tables.sch_settings
      .map((row) => Number(row.start_month))
      .filter((value) => Number.isInteger(value) && value >= 1 && value <= 12),
  );
  if (startMonths.size !== 1) {
    throw new Error(
      "Expected exactly one valid Smart School academic start month, found " +
        startMonths.size,
    );
  }
  const [academicYearStartMonth] = startMonths;

  if (!tables.sessions.some((row) => String(row.id) === currentSessionId)) {
    throw new Error(
      "Configured current Smart School session does not exist in sessions",
    );
  }

  const studentById = new Map(
    tables.students.map((row) => [String(row.id), row]),
  );

  const projection = {
    projection_metadata: {
      source_system: "smart_school_7_2",
      source_sha256: createHash("sha256").update(sql).digest("hex"),
      contains_direct_identifiers: false,
      current_session_ref: pseudonym(key, "sessions", currentSessionId),
      academic_year_start_month: academicYearStartMonth,
      session_date_rule:
        "Smart School sessionYearDetails(session, start_month) semantics",
      status_rule:
        "active when enrollment belongs to configured current session, student is active, and leave/alumni flags are clear",
    },
    sessions: tables.sessions.map((row) => ({
      id: pseudonym(key, "sessions", row.id),
      label: String(row.session).trim(),
      ...sessionYearRange(row.session, academicYearStartMonth),
    })),
    classes: tables.classes.map((row) => ({
      id: pseudonym(key, "classes", row.id),
      label: String(row.class).trim(),
    })),
    sections: tables.sections.map((row) => ({
      id: pseudonym(key, "sections", row.id),
      label: String(row.section).trim(),
    })),
    class_sections: tables.class_sections.map((row) => ({
      id: pseudonym(key, "class_sections", row.id),
      class_id: pseudonym(key, "classes", row.class_id),
      section_id: pseudonym(key, "sections", row.section_id),
    })),
    students: tables.students.map((row) => ({
      id: pseudonym(key, "students", row.id),
      student_number: pseudonym(key, "student-number", row.admission_no),
    })),
    student_sessions: tables.student_session.map((row) => {
      const student = studentById.get(String(row.student_id));
      const active =
        String(row.session_id) === currentSessionId &&
        String(student?.is_active ?? "").toLowerCase() === "yes" &&
        zeroFlag(row.is_leave) &&
        zeroFlag(row.is_alumni);

      return {
        id: pseudonym(key, "student_session", row.id),
        student_id: pseudonym(key, "students", row.student_id),
        session_id: pseudonym(key, "sessions", row.session_id),
        class_id: pseudonym(key, "classes", row.class_id),
        section_id: pseudonym(key, "sections", row.section_id),
        status: active ? "active" : "historical",
      };
    }),
  };

  projection.expected_counts = Object.fromEntries(
    [
      "sessions",
      "classes",
      "sections",
      "class_sections",
      "students",
      "student_sessions",
    ].map((collection) => [collection, projection[collection].length]),
  );

  return projection;
}

async function main() {
  const [inputPath, outputPath] = process.argv.slice(2);
  if (!inputPath || !outputPath) {
    throw new Error(
      "Usage: SMART_SCHOOL_PSEUDONYMIZATION_KEY=<secret> node tools/legacy-migration/project_sis_rehearsal.mjs <smart-school.sql> <sanitized-output.json>",
    );
  }

  const key = process.env.SMART_SCHOOL_PSEUDONYMIZATION_KEY;
  requirePseudonymizationKey(key);

  const sql = await readFile(inputPath, "utf8");
  const projection = projectSisRehearsalSql(sql, key);
  await writeFile(outputPath, JSON.stringify(projection, null, 2) + "\n", {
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
