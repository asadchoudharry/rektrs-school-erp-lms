<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Domain\DataLifecycle\Support\DataLifecyclePolicyCatalog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StageTenantRetentionPolicy
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{policy:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.manage');
        DataLifecyclePolicyCatalog::assertRetentionRules($input['retention_rules']);
        if (! in_array($input['data_region'], DataLifecyclePolicyCatalog::DATA_REGIONS, true)) {
            throw ValidationException::withMessages(['data_region' => 'The data region is not allowlisted.']);
        }
        $tenantId = $this->tenantContext->tenantId();
        $version = (int) $input['expected_version'] + 1;
        $policyChecksum = DataLifecycleEvidence::checksum([
            'version' => $version,
            'data_region' => $input['data_region'],
            'retention_rules' => $input['retention_rules'],
            'effective_at' => $input['effective_at'] ?? null,
        ]);

        return DB::transaction(function () use ($actor, $tenantId, $input, $version, $policyChecksum): array {
            $latestVersion = (int) DB::table('tenant_data_retention_policies')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->max('version');
            if ($latestVersion !== (int) $input['expected_version']) {
                $existing = DB::table('tenant_data_retention_policies')
                    ->where('tenant_id', $tenantId)
                    ->where('version', $version)
                    ->first();
                if ($existing && $existing->policy_checksum === $policyChecksum) {
                    return ['policy' => $existing, 'replayed' => true];
                }
                throw ValidationException::withMessages([
                    'expected_version' => 'Retention policy version changed; reload before staging.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_retention_policies')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'version' => $version,
                'data_region' => $input['data_region'],
                'retention_rules' => json_encode($input['retention_rules'], JSON_THROW_ON_ERROR),
                'status' => 'pending_approval',
                'requested_by_hash' => DataLifecycleEvidence::actorHash($actor),
                'policy_checksum' => $policyChecksum,
                'effective_at' => $input['effective_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.retention_policy.staged',
                'aggregate_type' => 'tenant_data_retention_policy',
                'aggregate_id' => $id,
                'after' => ['version' => $version, 'status' => 'pending_approval', 'policy_checksum' => $policyChecksum],
                'occurred_at' => now(),
            ]);

            return [
                'policy' => DB::table('tenant_data_retention_policies')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
