<?php

namespace App\Domain\Entitlements\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Entitlements\Support\EntitlementEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestTenantFeatureControl
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{control:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.entitlements.controls.request');
        $tenantId = $this->tenantContext->tenantId();

        if ($input['control_type'] === 'kill_switch' && (
            $input['desired_state'] !== 'disabled' || (int) $input['allocation_basis_points'] !== 0
        )) {
            throw ValidationException::withMessages([
                'control_type' => 'A kill switch must disable the feature with zero allocation.',
            ]);
        }

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $existing = DB::table('tenant_feature_control_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key', $input['request_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Feature-control key was replayed with different evidence.',
                    ]);
                }

                return ['control' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            $now = now();
            DB::table('tenant_feature_control_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'request_key' => $input['request_key'],
                'feature_key' => $input['feature_key'],
                'control_type' => $input['control_type'],
                'desired_state' => $input['desired_state'],
                'allocation_basis_points' => $input['allocation_basis_points'],
                'cohort_rule_checksum' => $input['cohort_rule_checksum'],
                'evidence_checksum' => $input['evidence_checksum'],
                'status' => 'pending',
                'requested_by_hash' => EntitlementEvidence::actorHash($actor),
                'effective_at' => $input['effective_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.control.requested',
                'aggregate_type' => 'tenant_feature_control',
                'aggregate_id' => $id,
                'after' => [
                    'feature_key' => $input['feature_key'],
                    'control_type' => $input['control_type'],
                    'evidence_checksum' => $input['evidence_checksum'],
                ],
                'occurred_at' => $now,
            ]);

            return [
                'control' => DB::table('tenant_feature_control_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
