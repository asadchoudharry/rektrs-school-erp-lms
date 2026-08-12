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

final class RequestTenantEntitlementOverride
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{override:object,replayed:bool} */
    public function handle(User $actor, string $tenantId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.entitlements.overrides.request');
        abort_unless($tenantId === $this->tenantContext->tenantId(), 404);

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $entitlement = DB::table('feature_entitlements')
                ->where('tenant_id', $tenantId)
                ->where('feature_key', $input['feature_key'])
                ->lockForUpdate()
                ->first();
            abort_unless($entitlement, 404);

            if ((int) $entitlement->version !== (int) $input['expected_entitlement_version']) {
                throw ValidationException::withMessages([
                    'expected_entitlement_version' => 'Entitlement version is stale.',
                ]);
            }

            $checksum = EntitlementEvidence::checksum([
                'tenant_id' => $tenantId,
                'feature_key' => $input['feature_key'],
                'desired_enabled' => $input['desired_enabled'],
                'desired_limits' => $input['desired_limits'],
                'reason_code' => $input['reason_code'],
                'expected_entitlement_version' => $input['expected_entitlement_version'],
                'expires_at' => $input['expires_at'],
            ]);
            $existing = DB::table('tenant_entitlement_override_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key', $input['request_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->request_checksum !== $checksum) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Override key was replayed with different content.',
                    ]);
                }

                return ['override' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            $now = now();
            DB::table('tenant_entitlement_override_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'request_key' => $input['request_key'],
                'feature_key' => $input['feature_key'],
                'desired_enabled' => $input['desired_enabled'],
                'desired_limits' => json_encode($input['desired_limits'], JSON_THROW_ON_ERROR),
                'reason_code' => $input['reason_code'],
                'expected_entitlement_version' => $input['expected_entitlement_version'],
                'status' => 'pending',
                'requested_by_hash' => EntitlementEvidence::actorHash($actor),
                'request_checksum' => $checksum,
                'expires_at' => $input['expires_at'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.override.requested',
                'aggregate_type' => 'tenant_entitlement_override',
                'aggregate_id' => $id,
                'after' => ['feature_key' => $input['feature_key'], 'request_checksum' => $checksum],
                'occurred_at' => $now,
            ]);

            return [
                'override' => DB::table('tenant_entitlement_override_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
