import assert from "node:assert/strict";
import { access, readFile } from "node:fs/promises";
import test from "node:test";
import { reconcileAddonCompatibilityCenter } from "../tools/data-reconciliation/reconcile_addon_compatibility_center.mjs";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [migration, operations, controller, routes, provider, openapi, typescript, dart, workspace, shell, styles, acceptance, migrationMap, phaseStatus, parity, delivery, fixtureText] = await Promise.all([
  read("apps/platform/database/migrations/2026_07_31_090000_create_addon_compatibility_center.php"),
  read("apps/platform/app/Domain/Platform/GovernedAddonCompatibilityOperations.php"),
  read("apps/platform/app/Http/Controllers/Api/V1/Platform/AddonCompatibilityCenterController.php"),
  read("apps/platform/routes/api.php"),
  read("apps/platform/app/Providers/AppServiceProvider.php"),
  read("packages/api-contracts/openapi.yaml"),
  read("packages/api-contracts/generated/typescript/addon-compatibility-client.ts"),
  read("apps/mobile/lib/api/generated/addon_compatibility_api.dart"),
  read("app/addon-control-workspace.tsx"),
  read("app/platform-shell.tsx"),
  read("app/globals.css"),
  read("docs/ADDON_COMPATIBILITY_CENTER_ACCEPTANCE.md"),
  read("docs/migration/ADDON_COMPATIBILITY_CENTER_MAP.md"),
  read("docs/PHASE_STATUS.md"),
  read("docs/FEATURE_PARITY_MATRIX.md"),
  read("app/delivery-data.ts"),
  read("tools/data-reconciliation/fixtures/addon-compatibility-center-sanitized-sample.json"),
]);
const fixture = JSON.parse(fixtureText);

test("add-on compatibility migration creates thirteen forced-RLS evidence tables", () => {
  for (const table of [
    "legacy_addon_sources", "legacy_addon_versions", "legacy_addon_compatibility_profiles",
    "legacy_addon_capability_mappings", "legacy_addon_conflict_findings",
    "legacy_addon_activation_requests", "legacy_addon_activation_approvals",
    "legacy_addon_upgrade_rehearsals", "legacy_addon_installations",
    "legacy_addon_runtime_evidence", "legacy_addon_rollback_receipts",
    "legacy_addon_reconciliations", "legacy_addon_audit_receipts",
  ]) assert.match(migration, new RegExp(`Schema::create\\('${table}'`), table);
  assert.match(migration, /FORCE ROW LEVEL SECURITY/);
  assert.match(migration, /current_setting\('app\.tenant_id', true\)/);
  assert.match(migration, /unique\(\['tenant_id', 'bundle_checksum'\]\)/);
  assert.doesNotMatch(migration, /\$table->(?:string|text)\('(?:name|email|phone|password|secret|token)'/);
});

test("governed add-on operations preserve target authority, maker-checker and rollback", () => {
  for (const invariant of [
    "Add-on sources require an allowlisted archive checksum and cannot be counted twice",
    "Compatibility publication requires exact Smart School, target release and dependency evidence",
    "Capability mappings cannot overwrite an authoritative target bounded context",
    "Blocking collisions quarantine activation",
    "Activation approval requires unexpired exact preview, zero blockers and a different actor",
    "Upgrade rehearsal requires checksummed migration and rollback plans",
    "Installation requires an approved activation and matching target release",
    "Runtime evidence cannot mark a source-only rehearsal production ready",
    "Rollback requires a pre-install checkpoint and separate authority",
    "Add-on reconciliation requires all eleven authorized modules, exact capability totals and zero blockers",
  ]) assert.ok(operations.includes(invariant), invariant);
  assert.match(provider, /platform\.addons\.approve/);
  assert.match(provider, /platform_extension_worker/);
});

test("Laravel, OpenAPI, TypeScript and Dart expose thirteen add-on operations", () => {
  const paths = [
    "/api/v1/platform/addons/catalog",
    "/api/v1/platform/addons/sources",
    "/api/v1/platform/addons/sources/{source}/versions",
    "/api/v1/platform/addons/versions/{version}/compatibility-profiles",
    "/api/v1/platform/addons/versions/{version}/capability-mappings",
    "/api/v1/platform/addons/versions/{version}/conflict-findings",
    "/api/v1/platform/addons/compatibility-profiles/{profile}/activation-requests",
    "/api/v1/platform/addons/activation-requests/{activation}/approval",
    "/api/v1/platform/addons/activation-requests/{activation}/upgrade-rehearsals",
    "/api/v1/platform/addons/activation-requests/{activation}/installations",
    "/api/v1/platform/addons/installations/{installation}/runtime-evidence",
    "/api/v1/platform/addons/installations/{installation}/rollback",
    "/api/v1/platform/addons/reconciliations",
  ];
  for (const path of paths) {
    assert.ok(openapi.includes(path), path);
    const tsPath = path.replaceAll("{source}", "${sourceId}").replaceAll("{version}", "${versionId}").replaceAll("{profile}", "${profileId}").replaceAll("{activation}", "${activationId}").replaceAll("{installation}", "${installationId}");
    const dartPath = path.replaceAll("{source}", "$sourceId").replaceAll("{version}", "$versionId").replaceAll("{profile}", "$profileId").replaceAll("{activation}", "$activationId").replaceAll("{installation}", "$installationId");
    assert.ok(typescript.includes(tsPath) || typescript.includes(path), `TypeScript ${path}`);
    assert.ok(dart.includes(dartPath) || dart.includes(path), `Dart ${path}`);
  }
  assert.match(routes, /prefix\('v1\/platform\/addons'\)/);
  assert.match(controller, /blocking_finding_count/);
  assert.match(controller, /passed_control_count/);
  assert.match(typescript, /x-tenant-id/);
  assert.match(dart, /X-Tenant-ID/);
});

test("interactive Add-on Control workspace covers compatibility through exact assurance", () => {
  for (const label of [
    "Protect the rebuild. Preserve every authorized capability.",
    "Verify all 11 compatibility profiles",
    "Approve capability map",
    "Approve activation",
    "Run non-production rehearsal",
    "Run 24-control reconciliation",
  ]) assert.ok(workspace.includes(label), label);
  assert.match(shell, /AddonControlWorkspace/);
  assert.match(shell, /active === "addon-control"/);
  assert.match(styles, /\.addon-workspace/);
  assert.match(styles, /@media \(max-width: 760px\)/);
});

test("sanitized add-on rehearsal passes 64 rows and 24 controls without claiming production", () => {
  const report = reconcileAddonCompatibilityCenter(fixture);
  assert.equal(report.report_version, "addon-compatibility-reconciliation-v1");
  assert.equal(report.summary.evidence_rows, 64);
  assert.equal(report.summary.checks, 24);
  assert.equal(report.summary.passed_checks, 24);
  assert.equal(report.summary.blocking_items, 0);
  assert.equal(report.summary.ready_for_rehearsal, true);
  assert.equal(report.summary.ready_for_production, false);
  assert.match(acceptance, /64 evidence-row \/ 24-control/);
  assert.match(acceptance, /24 passing controls/);
});

test("reconciliation rejects sensitive, foreign, duplicate and uncontrolled add-on evidence", () => {
  const forged = structuredClone(fixture);
  forged.metadata.email = "forbidden@example.test";
  forged.evidence_groups[0].tenant_id = "64000000-0000-7000-8000-000000000999";
  forged.governance.authorized_addon_codes.pop();
  forged.governance.bundle_checksum_deduplicated = false;
  forged.governance.license_and_source_receipts_verified = false;
  forged.governance.version_manifests_complete = false;
  forged.governance.compatibility_profiles_exact = false;
  forged.governance.capability_mappings_complete = false;
  forged.governance.authoritative_targets_never_overwritten = false;
  forged.governance.blocking_collisions_zero = false;
  forged.governance.activation_approved_by_hash = forged.governance.activation_requested_by_hash;
  forged.governance.activation_previews_current_and_exact = false;
  forged.governance.upgrade_rehearsals_balanced = false;
  forged.governance.rollback_checkpoints_verified = false;
  forged.governance.source_rehearsal_not_production = false;
  forged.governance.audit_receipts_linked = false;
  forged.controls[0].passed = false;
  const report = reconcileAddonCompatibilityCenter(forged);
  const issues = new Set(report.review_items.map((item) => item.issue_type));
  for (const issue of [
    "direct_identifier_or_secret_material", "cross_tenant_addon_row", "authorized_addon_inventory_drift",
    "duplicate_bundle_source", "unverified_addon_source", "invalid_addon_version_manifest",
    "invalid_addon_compatibility_profile", "incomplete_addon_capability_map",
    "authoritative_target_overwrite", "blocking_addon_collision", "invalid_addon_activation_approval",
    "stale_addon_activation_preview", "invalid_addon_upgrade_rehearsal",
    "invalid_addon_rollback_checkpoint", "unsafe_addon_runtime_promotion",
    "orphan_addon_audit_receipt", "addon_control_total_drift",
  ]) assert.ok(issues.has(issue), issue);
  assert.equal(report.summary.ready_for_rehearsal, false);
  assert.equal(report.summary.ready_for_production, false);
});

test("parity and delivery evidence map every authorized add-on without overclaiming runtime", async () => {
  for (const code of [
    "LEG-ADDON-CBSE_EXAMINATION", "LEG-ADDON-GMEET_LIVE_CLASS", "LEG-ADDON-MULTI_BRANCH",
    "LEG-ADDON-ONLINE_COURSE", "LEG-ADDON-QR_CODE_ATTENDANCE", "LEG-ADDON-QUICK_FEES_CREATE",
    "LEG-ADDON-THERMAL_PRINT", "LEG-ADDON-TWO_FACTOR_AUTHENTICATION",
    "LEG-ADDON-WHATSAPP_MESSAGING", "LEG-ADDON-ZOOM_LIVE_CLASS",
  ]) assert.match(parity, new RegExp(`${code}.*source applied`), code);
  assert.match(migrationMap, /do not copy legacy runtime ownership/i);
  assert.match(migrationMap, /ready_for_production: false/);
  await access(new URL("docs/migration/phase-addon-compatibility-center-sample-rehearsal-report.json", root));
  assert.match(acceptance, /Runtime gates still required/);
  assert.match(phaseStatus, /64-row\/24-control add-on reconciliation/);
  assert.match(delivery, /Add-on Compatibility, Activation & Upgrade Control Center/);
});
