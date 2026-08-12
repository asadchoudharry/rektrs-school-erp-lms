<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\GovernedAddonCompatibilityOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class AddonCompatibilityCenterController extends Controller
{
    public function catalog(Request $request, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->catalog($request->user(), $request->validate([
            'status' => ['nullable', 'string', 'max:24'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]))]);
    }

    public function source(Request $request, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->recordSource($request->user(), $request->validate([
            'source_key' => ['required', 'string', 'min:16', 'max:180'],
            'bundle_checksum' => $this->checksum(),
            'license_evidence_checksum' => $this->checksum(),
            'module_count' => ['required', 'integer', 'in:11'],
        ])));
    }

    public function version(Request $request, string $source, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->recordVersion($request->user(), $source, $request->validate([
            'addon_code' => ['required', 'string', 'max:64'],
            'version' => ['required', 'string', 'max:32'],
            'archive_checksum' => $this->checksum(),
            'manifest_checksum' => $this->checksum(),
            'file_count' => ['required', 'integer', 'min:1'],
        ])));
    }

    public function compatibility(Request $request, string $version, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->stageCompatibility($request->user(), $version, $request->validate([
            'profile_key' => ['required', 'string', 'min:16', 'max:180'],
            'legacy_platform_version' => ['required', 'string', 'max:32'],
            'target_release' => ['required', 'string', 'max:48'],
            'database_contract_checksum' => $this->checksum(),
            'route_contract_checksum' => $this->checksum(),
            'permission_contract_checksum' => $this->checksum(),
            'dependency_contract_checksum' => $this->checksum(),
        ])));
    }

    public function mapping(Request $request, string $version, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->mapCapability($request->user(), $version, $request->validate([
            'mapping_key' => ['required', 'string', 'min:16', 'max:180'],
            'legacy_capability_code' => ['required', 'string', 'max:96'],
            'target_bounded_context' => ['required', 'string', 'max:96'],
            'target_capability_code' => ['required', 'string', 'max:120'],
            'mapping_checksum' => $this->checksum(),
            'decision' => ['required', 'in:map,retire,replace'],
        ])));
    }

    public function finding(Request $request, string $version, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->recordFinding($request->user(), $version, $request->validate([
            'finding_key' => ['required', 'string', 'min:16', 'max:180'],
            'conflict_type' => ['required', 'in:schema,route,permission,dependency,provider,ui'],
            'severity' => ['required', 'in:low,medium,high,critical'],
            'target_reference_hash' => $this->checksum(),
            'evidence_checksum' => $this->checksum(),
            'remediation_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'status' => ['required', 'in:open,remediated,accepted'],
        ])));
    }

    public function activation(Request $request, string $profile, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->requestActivation($request->user(), $profile, $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'scope_checksum' => $this->checksum(),
            'impact_preview_checksum' => $this->checksum(),
            'rollback_plan_checksum' => $this->checksum(),
            'blocking_finding_count' => ['required', 'integer', 'min:0'],
            'evidence_expires_at' => ['required', 'date', 'after:now'],
        ])));
    }

    public function approval(Request $request, string $activation, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approveActivation($request->user(), $activation, $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'impact_preview_checksum' => $this->checksum(),
            'rollback_plan_checksum' => $this->checksum(),
            'evidence_checksum' => $this->checksum(),
        ]))]);
    }

    public function rehearsal(Request $request, string $activation, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->rehearseUpgrade($request->user(), $activation, $request->validate([
            'rehearsal_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_snapshot_checksum' => $this->checksum(),
            'target_snapshot_checksum' => $this->checksum(),
            'migration_plan_checksum' => $this->checksum(),
            'rollback_checkpoint_checksum' => $this->checksum(),
            'control_count' => ['required', 'integer', 'min:1', 'max:200'],
            'passed_control_count' => ['required', 'integer', 'min:0', 'max:200'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'executed_at' => ['required', 'date'],
        ])));
    }

    public function installation(Request $request, string $activation, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->recordInstallation($request->user(), $activation, $request->validate([
            'installation_key' => ['required', 'string', 'min:16', 'max:180'],
            'target_release' => ['required', 'string', 'max:48'],
            'configuration_checksum' => $this->checksum(),
            'installed_at' => ['nullable', 'date'],
        ])));
    }

    public function runtimeEvidence(Request $request, string $installation, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->recordRuntimeEvidence($request->user(), $installation, $request->validate([
            'evidence_key' => ['required', 'string', 'min:16', 'max:180'],
            'environment' => ['required', 'in:rehearsal,staging,production_like'],
            'scenario_count' => ['required', 'integer', 'min:1'],
            'passed_scenario_count' => ['required', 'integer', 'min:0'],
            'foreign_tenant_access_count' => ['required', 'integer', 'min:0'],
            'evidence_checksum' => $this->checksum(),
            'verified_at' => ['required', 'date'],
        ])));
    }

    public function rollback(Request $request, string $installation, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->recordRollback($request->user(), $installation, $request->validate([
            'receipt_key' => ['required', 'string', 'min:16', 'max:180'],
            'checkpoint_checksum' => $this->checksum(),
            'result_checksum' => $this->checksum(),
            'requested_by' => ['required', 'uuid'],
            'status' => ['required', 'in:verified,failed'],
            'recorded_at' => ['required', 'date'],
        ])));
    }

    public function reconciliation(Request $request, GovernedAddonCompatibilityOperations $operations): JsonResponse
    {
        return $this->created($operations->reconcile($request->user(), $request->validate([
            'reconciliation_key' => ['required', 'string', 'min:16', 'max:180'],
            'snapshot_checksum' => $this->checksum(),
            'authorized_addon_count' => ['required', 'integer', 'in:11'],
            'version_count' => ['required', 'integer', 'min:11'],
            'mapping_count' => ['required', 'integer', 'min:11'],
            'profile_count' => ['required', 'integer', 'min:11'],
            'rehearsal_count' => ['required', 'integer', 'min:0'],
            'installation_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'in:24'],
            'passed_control_count' => ['required', 'integer', 'in:24'],
            'blocking_item_count' => ['required', 'integer', 'in:0'],
            'verified_at' => ['required', 'date'],
        ])));
    }

    /** @param array{data:mixed,replayed:bool} $result */
    private function created(array $result): JsonResponse
    {
        return response()->json(
            ['data' => $result['data'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    /** @return array<int, string> */
    private function checksum(): array
    {
        return ['required', 'regex:/^[a-f0-9]{64}$/'];
    }
}
