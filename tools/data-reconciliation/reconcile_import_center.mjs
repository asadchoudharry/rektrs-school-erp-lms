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

export function reconcileImportCenter(dataset) {
  const reviewItems = [];
  const add = (condition, issueType, detail) => {
    if (!condition) reviewItems.push({ issue_type: issueType, detail });
    return condition;
  };

  const templates = dataset.templates ?? [];
  const batches = dataset.batches ?? [];
  const validations = dataset.validations ?? [];
  const approvals = dataset.approvals ?? [];
  const chunks = dataset.chunks ?? [];
  const rollbacks = dataset.rollbacks ?? [];
  const reconciliations = dataset.reconciliations ?? [];
  const auditReceipts = dataset.audit_receipts ?? [];
  const templateById = new Map(templates.map((row) => [row.id, row]));
  const batchById = new Map(batches.map((row) => [row.id, row]));
  const validationByBatch = new Map(validations.map((row) => [row.batch_id, row]));

  const checks = [
    add(!hasDirectIdentifier(dataset), "direct_identifier_or_secret", "Fixture contains a direct identifier, token, or secret."),
    add(duplicates(templates, "template_identity").length === 0, "duplicate_template_version", "Template key/version identity is duplicated."),
    add(templates.every((row) => row.status === "approved" && /^[a-f0-9]{64}$/.test(row.schema_signature)), "template_governance_failed", "Template is unsigned or unapproved."),
    add(duplicates(batches, "source_fingerprint").length === 0, "duplicate_source_fingerprint", "Source fingerprint is duplicated."),
    add(batches.every((row) => templateById.has(row.template_id)), "orphan_import_template", "Batch references a missing template."),
    add(validations.every((row) => {
      const batch = batchById.get(row.batch_id);
      return batch && row.valid_row_count + row.invalid_row_count === batch.source_row_count;
    }), "validation_row_drift", "Validation totals do not match the batch source total."),
    add(validations.every((row) => {
      const batch = batchById.get(row.batch_id);
      return batch && templateById.get(batch.template_id)?.schema_signature === row.schema_signature;
    }), "schema_signature_drift", "Validation schema signature differs from the approved template."),
    add(validations.every((row) => row.blocking_item_count === 0 && row.status === "passed"), "validation_blocker", "Validation contains blocking items."),
    add(approvals.every((row) => row.requested_by_hash !== row.approved_by_hash), "import_self_approval", "Batch requester and approver are the same actor."),
    add(approvals.every((row) => validationByBatch.get(row.batch_id)?.report_checksum === row.validation_report_checksum), "approval_evidence_drift", "Approval does not bind the current validation report."),
    add(duplicates(chunks, "chunk_key_hash").length === 0, "duplicate_chunk_identity", "Chunk identity is duplicated."),
    add(batches.every((batch) => {
      const ordinals = chunks.filter((row) => row.batch_id === batch.id).map((row) => row.ordinal).sort((a, b) => a - b);
      return ordinals.every((ordinal, index) => ordinal === index + 1);
    }), "non_monotonic_chunk", "Chunk ordinals are not contiguous and monotonic."),
    add(chunks.every((row) => row.source_row_count === row.target_row_count + row.rejected_row_count), "chunk_row_drift", "Chunk source total differs from target plus rejected rows."),
    add(reconciliations.every((row) => {
      const batch = batchById.get(row.batch_id);
      const batchChunks = chunks.filter((chunk) => chunk.batch_id === row.batch_id);
      const targetRows = batchChunks.reduce((sum, chunk) => sum + chunk.target_row_count, 0);
      const rejectedRows = batchChunks.reduce((sum, chunk) => sum + chunk.rejected_row_count, 0);
      return batch
        && row.source_row_count === batch.source_row_count
        && row.target_row_count === targetRows
        && row.rejected_row_count === rejectedRows
        && row.source_row_count === row.target_row_count + row.rejected_row_count;
    }), "reconciliation_control_drift", "Reconciliation row controls differ from chunks or the batch."),
    add(reconciliations.every((row) => row.control_count === row.passed_control_count && row.blocking_item_count === 0 && row.status === "passed"), "reconciliation_blocker", "Not every reconciliation control passed."),
    add(rollbacks.every((row) => row.expected_record_count === row.reverted_record_count && row.executed_by_hash !== row.verified_by_hash && row.status === "verified"), "rollback_governance_failed", "Rollback lacks exact totals or dual control."),
  ];

  const sourceRows = dataset.control_totals?.source_rows ?? batches.reduce((sum, row) => sum + row.source_row_count, 0);
  const targetRows = dataset.control_totals?.target_rows ?? reconciliations.reduce((sum, row) => sum + row.target_row_count, 0);
  const passedChecks = checks.filter(Boolean).length;
  const blockingItems = reviewItems.length;

  return {
    report_version: "safe-import-center-v1",
    generated_from: "sanitized_rehearsal_fixture",
    summary: {
      source_rows: sourceRows,
      target_rows: targetRows,
      templates: templates.length,
      batches: batches.length,
      validations: validations.length,
      approvals: approvals.length,
      chunks: chunks.length,
      rollback_receipts: rollbacks.length,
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
  if (!fixturePath) throw new Error("Usage: node reconcile_import_center.mjs <fixture.json>");
  const fixture = JSON.parse(await readFile(fixturePath, "utf8"));
  process.stdout.write(`${JSON.stringify(reconcileImportCenter(fixture), null, 2)}\n`);
}
