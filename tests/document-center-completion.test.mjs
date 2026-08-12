import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";

import { reconcileDocumentCenter } from "../tools/data-reconciliation/reconcile_document_center.mjs";

const projectRoot = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, projectRoot), "utf8");

const [
  migration,
  operations,
  controller,
  routes,
  provider,
  openapi,
  typescript,
  dart,
  workspace,
  shell,
  styles,
  delivery,
  tracker,
  acceptance,
  migrationMap,
  fixtureText,
] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_30_010000_create_governed_document_center.php"),
  read("apps/platform/app/Domain/Documents/GovernedDocumentOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/DocumentCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/document-center-client.ts"),
  read("apps/mobile/lib/api/generated/document_center_api.dart"),
  read("app/document-center-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("app/delivery-data.ts"),
  read("docs/PHASE_STATUS.md"),
  read("docs/GOVERNED_DOCUMENT_CENTER_ACCEPTANCE.md"),
  read("docs/migration/GOVERNED_DOCUMENT_CENTER_MAP.md"),
  read("tools/data-reconciliation/fixtures/document-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("Document Center migration creates nine forced-RLS evidence tables", () => {
  for (const table of [
    "tenant_document_templates",
    "tenant_document_snapshots",
    "tenant_document_render_jobs",
    "tenant_document_artifacts",
    "tenant_document_release_approvals",
    "tenant_document_delivery_receipts",
    "tenant_document_revocations",
    "tenant_document_reconciliation_runs",
    "tenant_document_audit_receipts",
  ]) {
    assert.match(migration, new RegExp(`Schema::create\\('${table}'`));
    assert.match(migration, new RegExp(`'${table}'`));
  }
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:email|phone|object_key|destination|access_token|printer_address)'/);
});

test("templates, frozen snapshots and renders are versioned and replay safe", () => {
  assert.match(operations, /Template version replay has a different layout or policy checksum/);
  assert.match(operations, /source_record_count.*frozen_record_count/s);
  assert.match(operations, /Snapshot replay has a different frozen checksum/);
  assert.match(operations, /Render replay has conflicting template, snapshot, or input evidence/);
  assert.match(operations, /allowed_formats/);
  assert.match(operations, /greaterThanOrEqualTo/);
});

test("artifact quarantine, separate release approval and pseudonymous delivery fail closed", () => {
  assert.match(operations, /'status' => 'quarantined'/);
  assert.match(operations, /different approver/);
  assert.match(operations, /'status' => 'released'/);
  assert.match(operations, /destination_hash/);
  assert.match(operations, /provider_receipt_hash/);
  assert.match(operations, /Only a released, unexpired artifact can be delivered or printed/);
  assert.doesNotMatch(operations, /'email'\s*=>|'phone'\s*=>|raw_payload|access_token|printer_address/);
});

test("revocation and reconciliation retain dual authority and exact totals", () => {
  assert.match(operations, /requested_by_hash.*verified_by_hash/s);
  assert.match(operations, /separate request and verification actors/);
  assert.match(operations, /snapshot_record_count.*rendered_record_count/s);
  assert.match(operations, /released_artifact_count/);
  assert.match(operations, /delivery_receipt_count/);
  assert.match(operations, /revoked_artifact_count/);
  assert.match(operations, /'status' => \$passed \? 'passed' : 'blocked'/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose nine governed document operations", () => {
  const paths = [
    "/api/v1/platform/documents/templates",
    "/api/v1/platform/documents/templates/{template}/approval",
    "/api/v1/platform/documents/snapshots",
    "/api/v1/platform/documents/renders",
    "/api/v1/platform/documents/renders/{render}/artifacts",
    "/api/v1/platform/documents/artifacts/{artifact}/release",
    "/api/v1/platform/documents/artifacts/{artifact}/deliveries",
    "/api/v1/platform/documents/artifacts/{artifact}/revocations",
    "/api/v1/platform/documents/reconciliations",
  ];
  for (const path of paths) assert.ok(openapi.includes(path));
  for (const operation of [
    "stageDocumentTemplate",
    "approveDocumentTemplate",
    "captureDocumentSnapshot",
    "queueDocumentRender",
    "recordDocumentArtifact",
    "approveDocumentRelease",
    "recordDocumentDelivery",
    "revokeDocumentArtifact",
    "recordDocumentReconciliation",
  ]) assert.match(controller + typescript + dart + openapi, new RegExp(operation));
  assert.match(routes, /prefix\('v1\/platform\/documents'\)/);
  assert.match(routes, /tenant\.context/);
  assert.match(provider, /platform\.documents\.renders\.complete/);
  assert.match(provider, /platform_document_worker/);
  assert.match(provider, /platform_document_delivery_worker/);
});

test("Document Center UI exposes the complete interactive output workflow", () => {
  for (const label of [
    "GOVERNED DOCUMENTS, REPORTS & PRINT CENTER",
    "Approved document templates",
    "80mm receipt preview",
    "FROZEN DATA SNAPSHOT",
    "Artifact evidence",
    "Delivery and print receipts",
    "PUBLIC-SAFE VERIFICATION",
    "Snapshot-to-delivery controls",
    "Production rendering and printing remain fail-closed",
  ]) assert.match(workspace, new RegExp(label.replaceAll("&", "\\&")));
  for (const setter of [
    "setTemplateApproved",
    "setRenderState",
    "setPrinted",
    "setSent",
    "setReconciled",
    "setRevoked",
  ]) assert.match(workspace, new RegExp(setter));
  assert.match(shell, /Document Center/);
  assert.match(shell, /DocumentCenterWorkspace/);
  assert.match(styles, /\.document-workspace/);
  assert.match(styles, /@media \(max-width: 700px\)/);
});

test("sanitized document rehearsal passes 36 rows and 15 controls", () => {
  const report = reconcileDocumentCenter(fixture);
  assert.equal(report.report_version, "governed-document-center-v1");
  assert.equal(report.summary.source_rows, 1645);
  assert.equal(report.summary.target_rows, 1645);
  assert.equal(report.summary.evidence_rows, 36);
  assert.equal(report.summary.checks, 15);
  assert.equal(report.summary.passed_checks, 15);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
});

test("reconciliation rejects identifiers, drift, orphan renders, self approval and invalid delivery/revocation", () => {
  const forged = structuredClone(fixture);
  forged.templates[0].email = "forbidden@example.test";
  forged.snapshots[0].frozen_record_count -= 1;
  forged.renders[0].template_id = "00000000-0000-0000-0000-000000000000";
  forged.artifacts[1].verification_hash = forged.artifacts[0].verification_hash;
  forged.approvals[0].approved_by_hash = forged.approvals[0].requested_by_hash;
  forged.artifacts[0].status = "quarantined";
  forged.revocations[0].verified_by_hash = forged.revocations[0].requested_by_hash;
  forged.reconciliations[0].delivery_receipt_count -= 1;
  const report = reconcileDocumentCenter(forged);
  assert.equal(report.summary.ready_for_rehearsal, false);
  for (const issueType of [
    "direct_identifier_or_secret",
    "snapshot_record_drift",
    "orphan_render_input",
    "duplicate_verification_hash",
    "document_self_approval",
    "artifact_unreleased_delivery",
    "revocation_self_verification",
    "reconciliation_control_drift",
  ]) assert.ok(report.review_items.some((item) => item.issue_type === issueType));
});

test("delivery tracker records document governance without overstating runtime completion", () => {
  assert.match(delivery, /Governed Documents, Reports & Print Center/);
  assert.match(delivery, /36-row\/15-control/);
  assert.match(tracker, /Governed Document Center source complete/);
  assert.match(tracker, /ready_for_production: false/);
});

test("acceptance and migration evidence keep providers and approved data open", async () => {
  for (const file of [
    "docs/GOVERNED_DOCUMENT_CENTER_ACCEPTANCE.md",
    "docs/migration/GOVERNED_DOCUMENT_CENTER_MAP.md",
    "docs/migration/phase-governed-document-center-sample-rehearsal-report.json",
  ]) await access(new URL(file, projectRoot));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(acceptance, /must not be\s+presented as completed production rendering/);
  assert.match(migrationMap, /Do not migrate/);
  assert.match(migrationMap, /\*\*not ready for production\*\*/);
});
