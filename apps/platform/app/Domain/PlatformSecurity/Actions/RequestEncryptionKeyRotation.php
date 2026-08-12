<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RequestEncryptionKeyRotation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{request:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.keys.request');
        $tenantId = $this->tenantContext->tenantId();
        $requestKeyHash = SecurityEvidence::referenceHash($input['request_key']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $requestKeyHash): array {
            $existing = DB::table('security_key_rotation_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->target_version_checksum !== $input['target_version_checksum']) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Key-rotation request was replayed with a different target version.',
                    ]);
                }

                return ['request' => $existing, 'replayed' => true];
            }
            if (hash_equals($input['current_version_checksum'], $input['target_version_checksum'])) {
                throw ValidationException::withMessages([
                    'target_version_checksum' => 'Target key version must differ from the current version.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('security_key_rotation_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'request_key_hash' => $requestKeyHash,
                'key_reference_hash' => SecurityEvidence::referenceHash($input['key_reference']),
                'scope_code' => $input['scope_code'],
                'current_version_checksum' => $input['current_version_checksum'],
                'target_version_checksum' => $input['target_version_checksum'],
                'status' => 'pending_approval',
                'dry_run_checksum' => $input['dry_run_checksum'],
                'rollback_plan_checksum' => $input['rollback_plan_checksum'],
                'requested_by_hash' => SecurityEvidence::actorHash($actor),
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.key_rotation.requested',
                'security_key_rotation_request',
                $id,
                ['scope_code' => $input['scope_code'], 'status' => 'pending_approval', 'target_version_checksum' => $input['target_version_checksum']],
            );

            return [
                'request' => DB::table('security_key_rotation_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
