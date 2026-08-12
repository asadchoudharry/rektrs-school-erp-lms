import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const requiredCollections = [
  "courses",
  "sections",
  "items",
  "enrollments",
  "assignments",
  "submissions",
  "quiz_attempts",
  "live_sessions",
  "attendance_events",
  "campaigns",
  "deliveries",
  "artifacts",
  "interoperability_packages",
  "xapi_statements",
  "lti_launches",
  "moderation_events",
  "certificate_issuances",
  "delivery_attempts",
  "realtime_events",
];

const directIdentifierKey =
  /(?:^|_)(?:email|phone|mobile|password|token|secret|address|name|photo|join_url|recording_url|destination)(?:$|_)/i;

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

function identifierPaths(value, path = "$", matches = []) {
  if (Array.isArray(value)) {
    value.forEach((child, index) => identifierPaths(child, `${path}[${index}]`, matches));
  } else if (value !== null && typeof value === "object") {
    for (const [key, child] of Object.entries(value)) {
      const childPath = `${path}.${key}`;
      if (directIdentifierKey.test(key) && !key.endsWith("_hash")) matches.push(childPath);
      identifierPaths(child, childPath, matches);
    }
  }
  return matches;
}

function duplicates(rows, key) {
  const grouped = new Map();
  for (const row of rows) {
    const value = String(row[key] ?? "");
    if (!value) continue;
    grouped.set(value, [...(grouped.get(value) ?? []), String(row.id)]);
  }
  return [...grouped.entries()].filter(([, ids]) => ids.length > 1);
}

export function reconcileLmsCommunicationsExport(
  source,
  {
    sourceName = "smart-school-7.2-lms-communications-sanitized",
    sanitizedAt = "2026-07-28T00:00:00Z",
  } = {},
) {
  for (const collection of requiredCollections) {
    if (!Array.isArray(source[collection])) {
      throw new Error(`Missing required sanitized collection: ${collection}`);
    }
  }
  const forbidden = identifierPaths(source);
  if (forbidden.length > 0) {
    throw new Error(`Direct identifier fields are forbidden: ${forbidden.join(", ")}`);
  }

  const reviewItems = [];
  const checks = [];
  const courseIds = new Set(source.courses.map((row) => String(row.id)));
  const sectionIds = new Set(source.sections.map((row) => String(row.id)));
  const assignmentIds = new Set(source.assignments.map((row) => String(row.id)));
  const liveSessionIds = new Set(source.live_sessions.map((row) => String(row.id)));
  const campaignIds = new Set(source.campaigns.map((row) => String(row.id)));
  const deliveryIds = new Set(source.deliveries.map((row) => String(row.id)));
  const artifactIds = new Set(source.artifacts.map((row) => String(row.id)));

  const orphanRows = [
    ...source.sections
      .filter((row) => !courseIds.has(String(row.course_id)))
      .map((row) => ["online_course_section", row.id]),
    ...source.items
      .filter((row) => !sectionIds.has(String(row.section_id)))
      .map((row) => ["online_course_lesson", row.id]),
    ...source.enrollments
      .filter((row) => !courseIds.has(String(row.course_id)))
      .map((row) => ["online_course_start_date", row.id]),
    ...source.submissions
      .filter((row) => !assignmentIds.has(String(row.assignment_id)))
      .map((row) => ["online_course_assignment_submit", row.id]),
    ...source.attendance_events
      .filter((row) => !liveSessionIds.has(String(row.live_session_id)))
      .map((row) => ["conferences_history", row.id]),
    ...source.deliveries
      .filter((row) => !campaignIds.has(String(row.campaign_id)))
      .map((row) => ["notification_delivery", row.id]),
    ...source.interoperability_packages
      .filter(
        (row) =>
          !courseIds.has(String(row.course_id)) ||
          !artifactIds.has(String(row.artifact_id)),
      )
      .map((row) => ["online_course_section", row.id]),
    ...source.lti_launches
      .filter((row) => !courseIds.has(String(row.course_id)))
      .map((row) => ["lti_launch_evidence", row.id]),
    ...source.certificate_issuances
      .filter((row) => !courseIds.has(String(row.course_id)))
      .map((row) => ["online_course_certificate", row.id]),
    ...source.delivery_attempts
      .filter((row) => !deliveryIds.has(String(row.delivery_id)))
      .map((row) => ["notification_delivery_attempt", row.id]),
  ];
  orphanRows.forEach(([table, id]) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "orphan_learning_reference",
      source_table: table,
      source_id: String(id),
    }),
  );
  checks.push({
    name: "Course, assessment, live-session and campaign references",
    status: orphanRows.length === 0 ? "passed" : "blocked",
    blocked_rows: orphanRows.length,
  });

  const duplicateIdentities = [
    ...duplicates(source.enrollments, "enrollment_key"),
    ...duplicates(source.submissions, "idempotency_key"),
    ...duplicates(source.quiz_attempts, "idempotency_key"),
    ...duplicates(source.live_sessions, "external_event_key"),
    ...duplicates(source.attendance_events, "event_key"),
    ...duplicates(source.interoperability_packages, "package_key"),
    ...duplicates(source.xapi_statements, "statement_key"),
    ...duplicates(source.lti_launches, "launch_key"),
    ...duplicates(source.lti_launches, "nonce_hash"),
    ...duplicates(source.moderation_events, "event_key"),
    ...duplicates(source.certificate_issuances, "issuance_key"),
    ...duplicates(source.certificate_issuances, "verification_hash"),
    ...duplicates(source.artifacts, "artifact_key"),
    ...duplicates(source.delivery_attempts, "attempt_key"),
    ...duplicates(source.realtime_events, "event_key"),
  ];
  duplicateIdentities.forEach(([value, ids]) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "duplicate_learning_event_identity",
      source_table: "lms_or_provider_event",
      source_id: value,
      payload: { row_ids: ids },
    }),
  );
  checks.push({
    name: "Enrollment, submission and provider-event identity",
    status: duplicateIdentities.length === 0 ? "passed" : "blocked",
    blocked_rows: duplicateIdentities.length,
  });

  const scoreRows = [
    ...source.submissions.map((row) => ["online_course_assignment_evaluation", row.id, row.score_basis_points]),
    ...source.quiz_attempts.map((row) => ["online_course_exam_attempts", row.id, row.score_basis_points]),
    ...source.xapi_statements
      .filter((row) => row.score_basis_points !== null)
      .map((row) => ["xapi_statement", row.id, row.score_basis_points]),
  ];
  const invalidScores = scoreRows.filter(
    ([, , value]) => !Number.isSafeInteger(value) || value < 0 || value > 10000,
  );
  invalidScores.forEach(([table, id, value]) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_learning_score",
      source_table: table,
      source_id: String(id),
      payload: { score_basis_points: value },
    }),
  );
  checks.push({
    name: "Integer basis-point scores",
    status: invalidScores.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidScores.length,
  });

  const invalidChecksums = [
    ...source.courses.map((row) => ["online_courses", row.id, row.content_checksum]),
    ...source.items.map((row) => ["online_course_lesson", row.id, row.content_checksum]),
    ...source.attendance_events.map((row) => ["conferences_history", row.id, row.payload_checksum]),
    ...source.campaigns.map((row) => ["send_notification", row.id, row.content_checksum]),
    ...source.artifacts.map((row) => ["online_course_artifact", row.id, row.content_checksum]),
    ...source.interoperability_packages.map((row) => ["online_course_package", row.id, row.manifest_checksum]),
    ...source.xapi_statements.map((row) => ["xapi_statement", row.id, row.statement_checksum]),
    ...source.moderation_events.map((row) => ["course_discussion_post", row.id, row.evidence_checksum]),
    ...source.certificate_issuances.map((row) => ["online_course_certificate", row.id, row.evidence_checksum]),
    ...source.delivery_attempts.map((row) => ["notification_delivery_attempt", row.id, row.request_checksum]),
    ...source.realtime_events.map((row) => ["learning_realtime_event", row.id, row.payload_checksum]),
  ].filter(([, , checksum]) => checksum !== null && !/^[a-f0-9]{64}$/.test(String(checksum)));
  invalidChecksums.forEach(([table, id]) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_evidence_checksum",
      source_table: table,
      source_id: String(id),
    }),
  );
  checks.push({
    name: "Content, provider and message checksums",
    status: invalidChecksums.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidChecksums.length,
  });

  const invalidCampaigns = source.campaigns.filter(
    (row) =>
      !Array.isArray(row.channels) ||
      row.channels.length === 0 ||
      new Set(row.channels).size !== row.channels.length ||
      !row.consent_basis,
  );
  invalidCampaigns.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_communication_governance",
      source_table: "send_notification",
      source_id: String(row.id),
    }),
  );
  checks.push({
    name: "Channel, consent and audience governance",
    status: invalidCampaigns.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidCampaigns.length,
  });

  const invalidDeliveryHashes = source.deliveries.filter(
    (row) => !/^[a-f0-9]{64}$/.test(String(row.destination_hash ?? "")),
  );
  invalidDeliveryHashes.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_destination_hash",
      source_table: "notification_delivery",
      source_id: String(row.id),
    }),
  );
  checks.push({
    name: "Hashed communication destinations",
    status: invalidDeliveryHashes.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidDeliveryHashes.length,
  });

  const invalidExtensionHashes = [
    ...source.xapi_statements.flatMap((row) => [
      [row.id, row.actor_reference_hash],
      [row.id, row.object_iri_hash],
    ]),
    ...source.lti_launches.flatMap((row) => [
      [row.id, row.nonce_hash],
      [row.id, row.state_hash],
      [row.id, row.subject_reference_hash],
      [row.id, row.target_link_uri_hash],
      [row.id, row.jwt_evidence_checksum],
    ]),
    ...source.certificate_issuances.map((row) => [row.id, row.verification_hash]),
    ...source.realtime_events.map((row) => [row.id, row.channel_hash]),
  ].filter(([, hash]) => !/^[a-f0-9]{64}$/.test(String(hash ?? "")));
  invalidExtensionHashes.forEach(([id]) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_interoperability_hash",
      source_table: "learning_extension_evidence",
      source_id: String(id),
    }),
  );
  checks.push({
    name: "Pseudonymous interoperability and credential hashes",
    status: invalidExtensionHashes.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidExtensionHashes.length,
  });

  const unsafeArtifacts = source.artifacts.filter(
    (row) =>
      !String(row.storage_path ?? "").startsWith(
        `tenants/${String(row.tenant_ref ?? "")}/learning/`,
      ) ||
      !Number.isSafeInteger(row.size_bytes) ||
      row.size_bytes < 1 ||
      row.size_bytes > 536870912,
  );
  unsafeArtifacts.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "unsafe_learning_artifact",
      source_table: "online_course_artifact",
      source_id: String(row.id),
    }),
  );
  checks.push({
    name: "Tenant-isolated learning artifact storage",
    status: unsafeArtifacts.length === 0 ? "passed" : "blocked",
    blocked_rows: unsafeArtifacts.length,
  });

  const invalidRealtimeEvents = source.realtime_events.filter(
    (row) =>
      !["course_enrollment", "academic_section", "named_staff"].includes(
        row.audience_policy,
      ) ||
      !row.expires_at,
  );
  invalidRealtimeEvents.forEach((row) =>
    reviewItems.push({
      severity: "blocking",
      issue_type: "invalid_realtime_governance",
      source_table: "learning_realtime_event",
      source_id: String(row.id),
    }),
  );
  checks.push({
    name: "Realtime audience and expiry governance",
    status: invalidRealtimeEvents.length === 0 ? "passed" : "blocked",
    blocked_rows: invalidRealtimeEvents.length,
  });

  checks.push({ name: "Sanitized field boundary", status: "passed", blocked_rows: 0 });

  const observedCounts = Object.fromEntries(
    requiredCollections.map((name) => [name, source[name].length]),
  );
  return {
    source_name: sourceName,
    source_fingerprint: createHash("sha256").update(canonicalJson(source)).digest("hex"),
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
      ready_for_import: reviewItems.every((item) => item.severity !== "blocking"),
    },
  };
}

async function main() {
  const [inputPath, outputPath] = process.argv.slice(2);
  if (!inputPath || !outputPath) {
    throw new Error(
      "Usage: node reconcile_lms_communications.mjs <sanitized-source.json> <report.json>",
    );
  }
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileLmsCommunicationsExport(source);
  await writeFile(outputPath, `${JSON.stringify(report, null, 2)}\n`);
  process.stdout.write(`${JSON.stringify(report.summary)}\n`);
  process.exitCode = report.summary.ready_for_import ? 0 : 2;
}

if (import.meta.url === pathToFileURL(process.argv[1] ?? "").href) {
  main().catch((error) => {
    process.stderr.write(`${error.stack ?? error.message}\n`);
    process.exitCode = 1;
  });
}
