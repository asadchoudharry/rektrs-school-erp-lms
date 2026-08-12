import { readFile } from "node:fs/promises";

const directIdentifierKeys = new Set([
  "email",
  "phone",
  "mobile",
  "password",
  "secret",
  "token",
  "access_token",
  "refresh_token",
  "object_key",
  "destination",
  "printer_address",
]);

function hasDirectIdentifier(value) {
  if (Array.isArray(value)) return value.some(hasDirectIdentifier);
  if (!value || typeof value !== "object") {
    return typeof value === "string" && /(?:[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,})/i.test(value);
  }
  return Object.entries(value).some(([key, nested]) => directIdentifierKeys.has(key.toLowerCase()) || hasDirectIdentifier(nested));
}

function duplicates(rows, key) {
  const seen = new Set();
  return rows.filter((row) => {
    const value = row[key];
    if (seen.has(value)) return true;
    seen.add(value);
    return false;
  });
}

const isHash = (value) => typeof value === "string" && /^[a-f0-9]{64}$/.test(value);

export function reconcileDocumentCenter(dataset) {
  const reviewItems = [];
  const add = (condition, issueType, detail) => {
    if (!condition) reviewItems.push({ issue_type: issueType, detail });
    return condition;
  };

  const templates = dataset.templates ?? [];
  const snapshots = dataset.snapshots ?? [];
  const renders = dataset.renders ?? [];
  const artifacts = dataset.artifacts ?? [];
  const approvals = dataset.approvals ?? [];
  const deliveries = dataset.deliveries ?? [];
  const revocations = dataset.revocations ?? [];
  const reconciliations = dataset.reconciliations ?? [];
  const auditReceipts = dataset.audit_receipts ?? [];
  const templateById = new Map(templates.map((row) => [row.id, row]));
  const snapshotById = new Map(snapshots.map((row) => [row.id, row]));
  const renderById = new Map(renders.map((row) => [row.id, row]));
  const artifactById = new Map(artifacts.map((row) => [row.id, row]));

  const snapshotRecords = snapshots.reduce((sum, row) => sum + row.frozen_record_count, 0);
  const renderedRecords = artifacts.reduce((sum, row) => sum + row.rendered_record_count, 0);
  const checks = [
    add(!hasDirectIdentifier(dataset), "direct_identifier_or_secret", "Fixture contains a direct destination, identifier, object key, token, or secret."),
    add(duplicates(templates, "template_identity").length === 0, "duplicate_template_version", "Document template key/version identity is duplicated."),
    add(templates.every((row) => row.status === "approved" && isHash(row.layout_checksum) && isHash(row.policy_checksum)), "template_governance_failed", "Template is unsigned or unapproved."),
    add(duplicates(snapshots, "snapshot_key_hash").length === 0, "duplicate_snapshot_identity", "Snapshot identity is duplicated."),
    add(snapshots.every((row) => row.source_record_count === row.frozen_record_count && isHash(row.snapshot_checksum)), "snapshot_record_drift", "Snapshot source and frozen record controls differ."),
    add(renders.every((row) => templateById.get(row.template_id)?.status === "approved" && snapshotById.has(row.snapshot_id)), "orphan_render_input", "Render references a missing or unapproved template/snapshot."),
    add(duplicates(renders, "render_key_hash").length === 0, "duplicate_render_identity", "Render identity is duplicated."),
    add(artifacts.every((row) => renderById.has(row.render_id) && isHash(row.content_checksum) && isHash(row.verification_hash)), "artifact_evidence_failed", "Artifact lacks a render or checksum evidence."),
    add(duplicates(artifacts, "verification_hash").length === 0, "duplicate_verification_hash", "Artifact verification hash is duplicated."),
    add(approvals.every((row) => {
      const artifact = artifactById.get(row.artifact_id);
      const render = artifact && renderById.get(artifact.render_id);
      return artifact
        && render
        && row.requested_by_hash === render.requested_by_hash
        && row.requested_by_hash !== row.approved_by_hash
        && row.artifact_checksum === artifact.content_checksum;
    }), "document_self_approval", "Release approval is self-approved or not bound to the artifact checksum."),
    add(deliveries.every((row) => {
      const artifact = artifactById.get(row.artifact_id);
      return artifact
        && ["released", "revoked"].includes(artifact.status)
        && row.copy_count >= 1
        && row.copy_count <= 20
        && isHash(row.destination_hash)
        && isHash(row.provider_receipt_hash);
    }), "artifact_unreleased_delivery", "Delivery references an unreleased artifact or invalid pseudonymous receipt."),
    add(duplicates(deliveries, "delivery_key_hash").length === 0, "duplicate_delivery_receipt", "Delivery identity is duplicated."),
    add(revocations.every((row) => artifactById.get(row.artifact_id)?.status === "revoked"
      && row.requested_by_hash !== row.verified_by_hash
      && isHash(row.evidence_checksum)), "revocation_self_verification", "Revocation lacks a revoked artifact or separate verifier."),
    add(reconciliations.every((row) => row.snapshot_record_count === snapshotRecords
      && row.rendered_record_count === renderedRecords
      && row.snapshot_record_count === row.rendered_record_count
      && row.artifact_count === artifacts.length
      && row.released_artifact_count === approvals.length
      && row.delivery_receipt_count === deliveries.length
      && row.revoked_artifact_count === revocations.length), "reconciliation_control_drift", "Document reconciliation counts differ from the evidence ledger."),
    add(reconciliations.every((row) => row.control_count === row.passed_control_count
      && row.blocking_item_count === 0
      && row.status === "passed"), "reconciliation_blocker", "Not every document reconciliation control passed."),
  ];

  const passedChecks = checks.filter(Boolean).length;
  const blockingItems = reviewItems.length;
  const sourceRows = dataset.control_totals?.source_rows ?? snapshotRecords;
  const targetRows = dataset.control_totals?.target_rows ?? renderedRecords;

  return {
    report_version: "governed-document-center-v1",
    generated_from: "sanitized_document_fixture",
    summary: {
      source_rows: sourceRows,
      target_rows: targetRows,
      evidence_rows: templates.length + snapshots.length + renders.length + artifacts.length + approvals.length
        + deliveries.length + revocations.length + reconciliations.length + auditReceipts.length,
      templates: templates.length,
      snapshots: snapshots.length,
      renders: renders.length,
      artifacts: artifacts.length,
      approvals: approvals.length,
      delivery_receipts: deliveries.length,
      revocations: revocations.length,
      reconciliation_runs: reconciliations.length,
      audit_receipts: auditReceipts.length,
      checks: checks.length,
      passed_checks: passedChecks,
      blocking_items: blockingItems,
      ready_for_rehearsal: blockingItems === 0 && sourceRows === targetRows,
      ready_for_production: false,
    },
    review_items: reviewItems,
  };
}

if (process.argv[1] && import.meta.url === new URL(`file://${process.argv[1]}`).href) {
  const fixturePath = process.argv[2];
  if (!fixturePath) throw new Error("Usage: node reconcile_document_center.mjs <fixture.json>");
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileDocumentCenter(fixture), null, 2)}\n`);
}
