import { createHash } from "node:crypto";
import { readFile, writeFile } from "node:fs/promises";
import { pathToFileURL } from "node:url";

const collections = [
  "installations",
  "sessions",
  "checkpoints",
  "commands",
  "push_subscriptions",
  "offline_bundles",
  "deep_link_handoffs",
  "media_uploads",
  "background_jobs",
  "journey_acceptances",
  "release_artifacts",
];
const hashPattern = /^[a-f0-9]{64}$/;
const directContentKey = /(?:^|_)(?:name|email|phone|mobile|address|cnic|national_id|passport|access_token|refresh_token|push_token|secret_value)(?:$|_)/i;
const safeReferenceKeys = new Set(["token_secret_reference", "encryption_key_reference", "route_name"]);
const allowedCommands = new Set([
  "attendance.register.submit",
  "learning.submission.create",
  "learning.submission.grade",
  "communication.acknowledge",
  "payment.intent.create",
]);
const allowedRoutes = new Set(["payment.intent", "live.session", "document.view"]);
const allowedMediaPurposes = new Set(["assignment", "profile_document", "medical_note", "service_desk"]);
const allowedMediaTypes = new Set(["application/pdf", "image/jpeg", "image/png", "image/webp"]);
const allowedBackgroundTasks = new Set(["mobile.sync", "media.finalize", "push.receipts.pull"]);
const expectedJourneyGroups = new Set(["daily_experience", "academic", "learning", "family_finance", "operations"]);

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

function findDirectContent(value, path = "$", matches = []) {
  if (Array.isArray(value)) {
    value.forEach((child, index) => findDirectContent(child, `${path}[${index}]`, matches));
  } else if (value !== null && typeof value === "object") {
    for (const [key, child] of Object.entries(value)) {
      const childPath = `${path}.${key}`;
      if (
        directContentKey.test(key)
        && !safeReferenceKeys.has(key)
        && !key.endsWith("_hash")
        && !key.endsWith("_checksum")
      ) matches.push(childPath);
      findDirectContent(child, childPath, matches);
    }
  }
  return matches;
}

function duplicateRows(rows, key) {
  const seen = new Map();
  rows.forEach((row) => {
    const value = String(row[key] ?? "");
    if (!value) return;
    seen.set(value, [...(seen.get(value) ?? []), String(row.id)]);
  });
  return [...seen.entries()].filter(([, ids]) => ids.length > 1);
}

export function reconcileMobileFoundationExport(
  source,
  {
    sourceName = "smart-school-mobile-5-sanitized",
    sanitizedAt = "2026-07-29T00:00:00Z",
  } = {},
) {
  collections.forEach((collection) => {
    if (!Array.isArray(source[collection])) throw new Error(`Missing required sanitized collection: ${collection}`);
  });
  const directContent = findDirectContent(source);
  if (directContent.length > 0) {
    throw new Error(`Direct identifiers or raw mobile credentials are forbidden: ${directContent.join(", ")}`);
  }

  const checks = [];
  const reviewItems = [];
  const installations = new Map(source.installations.map((row) => [String(row.id), row]));

  const duplicateIdentities = [
    ...duplicateRows(source.installations, "installation_key"),
    ...duplicateRows(source.installations, "device_reference_hash"),
    ...duplicateRows(source.sessions, "session_key"),
    ...duplicateRows(source.checkpoints, "checkpoint_key"),
    ...duplicateRows(source.commands, "command_key"),
    ...duplicateRows(source.commands, "idempotency_key"),
    ...duplicateRows(source.push_subscriptions, "subscription_key"),
    ...duplicateRows(source.push_subscriptions, "token_reference_hash"),
    ...duplicateRows(source.offline_bundles, "bundle_key"),
    ...duplicateRows(source.deep_link_handoffs, "handoff_key"),
    ...duplicateRows(source.media_uploads, "upload_key"),
    ...duplicateRows(source.background_jobs, "job_key"),
    ...duplicateRows(source.background_jobs, "idempotency_key"),
    ...duplicateRows(source.journey_acceptances, "journey_key"),
    ...duplicateRows(source.release_artifacts, "artifact_key"),
  ];
  duplicateIdentities.forEach(([value, ids]) => reviewItems.push({
    severity: "blocking",
    issue_type: "duplicate_mobile_identity",
    source_table: "mobile",
    source_id: value,
    payload: { row_ids: ids },
  }));
  checks.push({ name: "Replay-safe mobile identities", status: duplicateIdentities.length === 0 ? "passed" : "blocked", blocked_rows: duplicateIdentities.length });

  const invalidInstallations = source.installations.filter((row) =>
    !hashPattern.test(String(row.user_reference_hash))
    || !hashPattern.test(String(row.device_reference_hash))
    || !hashPattern.test(String(row.device_public_key_hash))
    || !hashPattern.test(String(row.attestation_evidence_checksum))
    || !["android", "ios"].includes(row.platform)
    || !["passed", "pending", "failed", "unsupported"].includes(row.attestation_status)
    || !["trusted", "limited", "revoked"].includes(row.trust_state)
    || (row.trust_state === "trusted" && row.attestation_status !== "passed")
    || (row.trust_state === "revoked" && !row.revoked_at),
  );
  invalidInstallations.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_mobile_installation_trust", source_table: "mobile_app", source_id: String(row.id) }));
  checks.push({ name: "Hashed device identity and attestation trust", status: invalidInstallations.length === 0 ? "passed" : "blocked", blocked_rows: invalidInstallations.length });

  const invalidSessions = source.sessions.filter((row) => {
    const installation = installations.get(String(row.installation_id));
    return !installation
      || !hashPattern.test(String(row.access_token_hash))
      || !hashPattern.test(String(row.refresh_token_hash))
      || !Array.isArray(row.scopes)
      || row.scopes.length < 1
      || Date.parse(row.expires_at) <= Date.parse(row.issued_at)
      || Date.parse(row.refresh_expires_at) <= Date.parse(row.expires_at)
      || (installation.trust_state === "revoked" && !row.revoked_at);
  });
  invalidSessions.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_mobile_session", source_table: "mobile_session", source_id: String(row.id) }));
  checks.push({ name: "Hashed, expiring and revocable sessions", status: invalidSessions.length === 0 ? "passed" : "blocked", blocked_rows: invalidSessions.length });

  const sequencesByInstallation = new Map();
  const invalidCheckpoints = [];
  for (const row of [...source.checkpoints].sort((left, right) => Date.parse(left.pulled_at) - Date.parse(right.pulled_at))) {
    const prior = sequencesByInstallation.get(String(row.installation_id)) ?? 0;
    if (
      !installations.has(String(row.installation_id))
      || !Number.isSafeInteger(row.from_server_sequence)
      || !Number.isSafeInteger(row.to_server_sequence)
      || row.from_server_sequence < prior
      || row.to_server_sequence < row.from_server_sequence
      || row.change_count < 0
      || row.change_count > 500
      || !hashPattern.test(String(row.response_checksum))
    ) invalidCheckpoints.push(row);
    sequencesByInstallation.set(String(row.installation_id), Math.max(prior, Number(row.to_server_sequence ?? 0)));
  }
  invalidCheckpoints.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "invalid_or_backwards_mobile_cursor", source_table: "mobile_sync", source_id: String(row.id) }));
  checks.push({ name: "Monotonic checksummed pull checkpoints", status: invalidCheckpoints.length === 0 ? "passed" : "blocked", blocked_rows: invalidCheckpoints.length });

  const invalidCommands = source.commands.filter((row) =>
    !installations.has(String(row.installation_id))
    || !allowedCommands.has(row.command_type)
    || !hashPattern.test(String(row.aggregate_reference_hash))
    || !hashPattern.test(String(row.payload_checksum))
    || (row.expected_version != null && (!Number.isSafeInteger(row.expected_version) || row.expected_version < 0))
    || !["queued", "accepted", "conflict", "rejected"].includes(row.status),
  );
  invalidCommands.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_mobile_offline_command", source_table: "mobile_outbox", source_id: String(row.id) }));
  checks.push({ name: "Allowlisted idempotent offline commands", status: invalidCommands.length === 0 ? "passed" : "blocked", blocked_rows: invalidCommands.length });

  const invalidPush = source.push_subscriptions.filter((row) =>
    !installations.has(String(row.installation_id))
    || !["fcm", "apns"].includes(row.provider)
    || !hashPattern.test(String(row.token_reference_hash))
    || typeof row.token_secret_reference !== "string"
    || row.token_secret_reference.length < 12
    || !["user_opt_in", "guardian_opt_in", "institution_notice"].includes(row.consent_basis)
    || !["en", "ur", "ar"].includes(row.locale)
    || !["active", "revoked"].includes(row.status),
  );
  invalidPush.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_mobile_push_subscription", source_table: "mobile_notification", source_id: String(row.id) }));
  checks.push({ name: "Secret-referenced consent-aware push", status: invalidPush.length === 0 ? "passed" : "blocked", blocked_rows: invalidPush.length });

  const invalidBundles = source.offline_bundles.filter((row) =>
    !installations.has(String(row.installation_id))
    || !["student", "guardian", "teacher"].includes(row.role_scope)
    || !Array.isArray(row.collections)
    || row.collections.length < 1
    || row.to_server_sequence < row.from_server_sequence
    || !hashPattern.test(String(row.artifact_checksum))
    || typeof row.encryption_key_reference !== "string"
    || row.encryption_key_reference.length < 12
    || !Number.isSafeInteger(row.byte_size)
    || row.byte_size < 1
    || row.byte_size > 52_428_800
    || Date.parse(row.expires_at) <= Date.parse(row.generated_at)
    || !["ready", "downloaded", "expired", "revoked"].includes(row.status),
  );
  invalidBundles.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_mobile_offline_bundle", source_table: "mobile_offline_bundle", source_id: String(row.id) }));
  checks.push({ name: "Encrypted bounded and expiring offline bundles", status: invalidBundles.length === 0 ? "passed" : "blocked", blocked_rows: invalidBundles.length });

  const invalidDeepLinks = source.deep_link_handoffs.filter((row) =>
    !installations.has(String(row.installation_id))
    || !allowedRoutes.has(row.route_name)
    || !hashPattern.test(String(row.subject_reference_hash))
    || !hashPattern.test(String(row.request_checksum))
    || !["pending", "consumed", "rejected", "expired"].includes(row.status)
    || Date.parse(row.expires_at) <= Date.parse(row.created_at)
    || (row.status === "pending" && (row.truth_source !== "server_pending" || row.server_event_hash != null))
    || (row.status === "consumed" && (row.truth_source !== "server_webhook" || !hashPattern.test(String(row.server_event_hash))))
    || (row.route_name === "payment.intent" && row.status === "consumed" && row.truth_source !== "server_webhook"),
  );
  invalidDeepLinks.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_mobile_deep_link_truth", source_table: "mobile_handoff", source_id: String(row.id) }));
  checks.push({ name: "Server-verified expiring deep-link handoffs", status: invalidDeepLinks.length === 0 ? "passed" : "blocked", blocked_rows: invalidDeepLinks.length });

  const invalidMedia = source.media_uploads.filter((row) =>
    !installations.has(String(row.installation_id))
    || !allowedMediaPurposes.has(row.purpose)
    || !allowedMediaTypes.has(row.mime_type)
    || !Number.isSafeInteger(row.byte_size)
    || row.byte_size < 1
    || row.byte_size > 26_214_400
    || !hashPattern.test(String(row.owner_reference_hash))
    || !hashPattern.test(String(row.content_checksum))
    || !/^(r2|s3):\/\/[a-z0-9._/-]+$/.test(String(row.storage_reference))
    || !["pending", "passed", "rejected"].includes(row.scan_status)
    || !["quarantined", "ready", "rejected", "expired"].includes(row.status)
    || Date.parse(row.expires_at) <= Date.parse(row.created_at)
    || (row.status === "ready" && (row.scan_status !== "passed" || !row.released_at))
    || (row.status === "quarantined" && row.scan_status !== "pending"),
  );
  invalidMedia.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_or_unscanned_mobile_media", source_table: "mobile_media", source_id: String(row.id) }));
  checks.push({ name: "Checksummed media quarantine and scan release", status: invalidMedia.length === 0 ? "passed" : "blocked", blocked_rows: invalidMedia.length });

  const invalidBackgroundJobs = source.background_jobs.filter((row) =>
    !installations.has(String(row.installation_id))
    || !allowedBackgroundTasks.has(row.task_type)
    || !hashPattern.test(String(row.payload_checksum))
    || !["connected", "unmetered"].includes(row.network_constraint)
    || !Number.isSafeInteger(row.attempt_count)
    || row.attempt_count < 0
    || row.attempt_count > 5
    || !["queued", "running", "completed", "failed", "expired"].includes(row.status)
    || Date.parse(row.expires_at) <= Date.parse(row.scheduled_at)
    || Date.parse(row.expires_at) - Date.parse(row.scheduled_at) > 86_400_000
    || (row.status === "completed" && !row.completed_at),
  );
  invalidBackgroundJobs.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_mobile_background_job", source_table: "mobile_background_job", source_id: String(row.id) }));
  checks.push({ name: "Bounded idempotent background execution", status: invalidBackgroundJobs.length === 0 ? "passed" : "blocked", blocked_rows: invalidBackgroundJobs.length });

  const journeyGroups = new Set(source.journey_acceptances.map((row) => row.journey_group));
  const journeyScreenTotal = source.journey_acceptances.reduce((sum, row) => sum + Number(row.legacy_screen_count ?? 0), 0);
  const invalidJourneys = source.journey_acceptances.filter((row) =>
    !expectedJourneyGroups.has(row.journey_group)
    || !["student", "guardian", "teacher", "shared"].includes(row.role_scope)
    || !Number.isSafeInteger(row.legacy_screen_count)
    || row.legacy_screen_count < 1
    || !Number.isSafeInteger(row.api_operation_count)
    || row.api_operation_count < 1
    || !["bounded_read", "read_and_allowlisted_write", "read_and_versioned_write", "read_and_server_handoff"].includes(row.offline_policy)
    || !Array.isArray(row.locales)
    || !["en", "ur", "ar"].every((locale) => row.locales.includes(locale))
    || row.accessibility_status !== "source_accepted"
    || !hashPattern.test(String(row.evidence_checksum))
    || row.status !== "source_accepted",
  );
  const journeyRegisterInvalid = invalidJourneys.length > 0
    || journeyScreenTotal !== 89
    || journeyGroups.size !== expectedJourneyGroups.size
    || [...expectedJourneyGroups].some((group) => !journeyGroups.has(group));
  invalidJourneys.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "incomplete_mobile_journey_acceptance", source_table: "mobile_journey", source_id: String(row.id) }));
  if (journeyRegisterInvalid && invalidJourneys.length === 0) {
    reviewItems.push({ severity: "blocking", issue_type: "mobile_journey_register_does_not_reconcile", source_table: "mobile_journey", source_id: "register" });
  }
  checks.push({ name: "89-screen journey and accessibility parity", status: journeyRegisterInvalid ? "blocked" : "passed", blocked_rows: journeyRegisterInvalid ? Math.max(1, invalidJourneys.length) : 0 });

  const invalidReleaseArtifacts = source.release_artifacts.filter((row) =>
    !["android", "ios"].includes(row.platform)
    || !hashPattern.test(String(row.source_checksum))
    || !hashPattern.test(String(row.privacy_manifest_checksum))
    || !hashPattern.test(String(row.sbom_checksum))
    || !hashPattern.test(String(row.accessibility_report_checksum))
    || !hashPattern.test(String(row.prepared_by_hash))
    || !["quarantined", "source_ready", "approved"].includes(row.status)
    || (row.signing_identity_hash != null && !hashPattern.test(String(row.signing_identity_hash)))
    || (row.status === "approved" && (
      !hashPattern.test(String(row.signing_identity_hash))
      || !hashPattern.test(String(row.approved_by_hash))
      || row.prepared_by_hash === row.approved_by_hash
      || !row.approved_at
    ))
    || (row.status !== "approved" && (row.approved_by_hash != null || row.approved_at != null)),
  );
  invalidReleaseArtifacts.forEach((row) => reviewItems.push({ severity: "blocking", issue_type: "unsafe_mobile_release_evidence", source_table: "mobile_release", source_id: String(row.id) }));
  checks.push({ name: "Privacy, SBOM, accessibility and release approval evidence", status: invalidReleaseArtifacts.length === 0 ? "passed" : "blocked", blocked_rows: invalidReleaseArtifacts.length });

  const sourceChecksum = createHash("sha256").update(canonicalJson(source)).digest("hex");
  return {
    report_version: "phase-9-mobile-completion-v2",
    source_name: sourceName,
    sanitized_at: sanitizedAt,
    source_checksum: sourceChecksum,
    summary: {
      source_rows: collections.reduce((sum, collection) => sum + source[collection].length, 0),
      checks: checks.length,
      passed_checks: checks.filter((check) => check.status === "passed").length,
      blocking_items: reviewItems.length,
      ready_for_rehearsal: reviewItems.length === 0,
    },
    checks,
    review_items: reviewItems,
  };
}

async function main() {
  const [inputPath, outputPath] = process.argv.slice(2);
  if (!inputPath) throw new Error("Usage: node reconcile_mobile_foundation.mjs <sanitized-json> [report-json]");
  const source = JSON.parse(await readFile(inputPath, "utf8"));
  const report = reconcileMobileFoundationExport(source);
  const output = `${JSON.stringify(report, null, 2)}\n`;
  if (outputPath) await writeFile(outputPath, output);
  else process.stdout.write(output);
  if (!report.summary.ready_for_rehearsal) process.exitCode = 2;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  await main();
}
