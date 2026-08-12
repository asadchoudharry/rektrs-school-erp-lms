<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StageSecurityPolicyVersion
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{version:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.policies.request');
        $tenantId = $this->tenantContext->tenantId();
        $policyKeyHash = SecurityEvidence::referenceHash($input['policy_key']);
        $requestChecksum = SecurityEvidence::checksum([
            'version' => $input['version'],
            'classification_catalog_checksum' => $input['classification_catalog_checksum'],
            'retention_schedule_checksum' => $input['retention_schedule_checksum'],
            'transfer_rules_checksum' => $input['transfer_rules_checksum'],
            'minor_safety_checksum' => $input['minor_safety_checksum'],
            'effective_at' => $input['effective_at'] ?? null,
        ]);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $policyKeyHash,
            $requestChecksum,
        ): array {
            $existing = DB::table('security_policy_versions')
                ->where('tenant_id', $tenantId)
                ->where('policy_key_hash', $policyKeyHash)
                ->where('version', $input['version'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->request_checksum !== $requestChecksum) {
                    throw ValidationException::withMessages([
                        'version' => 'Security policy version was replayed with different evidence.',
                    ]);
                }

                return ['version' => $existing, 'replayed' => true];
            }

            $latestVersion = (int) DB::table('security_policy_versions')
                ->where('tenant_id', $tenantId)
                ->where('policy_key_hash', $policyKeyHash)
                ->lockForUpdate()
                ->max('version');
            if ((int) $input['version'] !== $latestVersion + 1) {
                throw ValidationException::withMessages([
                    'version' => 'Security policy versions must be monotonic without gaps.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('security_policy_versions')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'policy_key_hash' => $policyKeyHash,
                'version' => $input['version'],
                'status' => 'draft',
                'classification_catalog_checksum' => $input['classification_catalog_checksum'],
                'retention_schedule_checksum' => $input['retention_schedule_checksum'],
                'transfer_rules_checksum' => $input['transfer_rules_checksum'],
                'minor_safety_checksum' => $input['minor_safety_checksum'],
                'request_checksum' => $requestChecksum,
                'requested_by_hash' => SecurityEvidence::actorHash($actor),
                'effective_at' => $input['effective_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.policy.staged',
                'security_policy_version',
                $id,
                ['status' => 'draft', 'version' => $input['version'], 'request_checksum' => $requestChecksum],
            );

            return [
                'version' => DB::table('security_policy_versions')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
