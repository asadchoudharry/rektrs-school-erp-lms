<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestTenantOffboarding
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{request:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.manage');
        $tenantId = $this->tenantContext->tenantId();
        $requestKeyHash = DataLifecycleEvidence::referenceHash($input['request_key']);
        $requestChecksum = DataLifecycleEvidence::checksum([
            'reason_code' => $input['reason_code'],
            'expected_tenant_version' => $input['expected_tenant_version'],
            'retention_policy_version' => $input['retention_policy_version'],
            'final_export_id' => $input['final_export_id'] ?? null,
            'inventory_checksum' => $input['inventory_checksum'],
            'rollback_plan_checksum' => $input['rollback_plan_checksum'],
            'key_destruction_plan_checksum' => $input['key_destruction_plan_checksum'],
            'requested_for' => $input['requested_for'],
        ]);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $requestKeyHash,
            $requestChecksum,
        ): array {
            $policy = DB::table('tenant_data_retention_policies')
                ->where('tenant_id', $tenantId)
                ->where('version', $input['retention_policy_version'])
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();
            if (! $policy) {
                throw ValidationException::withMessages([
                    'retention_policy_version' => 'Offboarding requires an active approved retention policy.',
                ]);
            }
            if (! empty($input['final_export_id'])) {
                $finalExport = DB::table('tenant_data_export_jobs')
                    ->where('id', $input['final_export_id'])
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->first();
                if (! $finalExport || ! in_array($finalExport->status, ['approved_for_generation', 'available'], true)) {
                    throw ValidationException::withMessages([
                        'final_export_id' => 'Final export must be separately approved for the same tenant.',
                    ]);
                }
            }

            $existing = DB::table('tenant_offboarding_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->inventory_checksum !== $input['inventory_checksum']) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Offboarding request was replayed with a different inventory.',
                    ]);
                }

                return ['request' => $existing, 'replayed' => true];
            }

            $activeHoldCount = DB::table('tenant_legal_holds')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->count();
            $id = (string) Str::uuid7();
            DB::table('tenant_offboarding_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'final_export_id' => $input['final_export_id'] ?? null,
                'request_key_hash' => $requestKeyHash,
                'reason_code' => $input['reason_code'],
                'status' => $activeHoldCount > 0 ? 'blocked_by_hold' : 'pending_approval',
                'expected_tenant_version' => $input['expected_tenant_version'],
                'retention_policy_version' => $input['retention_policy_version'],
                'active_legal_hold_count' => $activeHoldCount,
                'requested_by_hash' => DataLifecycleEvidence::actorHash($actor),
                'inventory_checksum' => $input['inventory_checksum'],
                'rollback_plan_checksum' => $input['rollback_plan_checksum'],
                'key_destruction_plan_checksum' => $input['key_destruction_plan_checksum'],
                'requested_for' => $input['requested_for'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.offboarding.requested',
                'aggregate_type' => 'tenant_offboarding_request',
                'aggregate_id' => $id,
                'after' => [
                    'status' => $activeHoldCount > 0 ? 'blocked_by_hold' : 'pending_approval',
                    'request_checksum' => $requestChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return [
                'request' => DB::table('tenant_offboarding_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
