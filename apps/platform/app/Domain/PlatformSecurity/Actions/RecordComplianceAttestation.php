<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordComplianceAttestation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{attestation:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.attestations.record');
        $tenantId = $this->tenantContext->tenantId();
        $attestationKeyHash = SecurityEvidence::referenceHash($input['attestation_key']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $attestationKeyHash): array {
            $existing = DB::table('compliance_attestations')
                ->where('tenant_id', $tenantId)
                ->where('attestation_key_hash', $attestationKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->evidence_bundle_checksum !== $input['evidence_bundle_checksum']) {
                    throw ValidationException::withMessages([
                        'attestation_key' => 'Attestation key was replayed with different evidence.',
                    ]);
                }

                return ['attestation' => $existing, 'replayed' => true];
            }
            if ((int) $input['passed_control_count'] > (int) $input['control_count']) {
                throw ValidationException::withMessages([
                    'passed_control_count' => 'Passed control count cannot exceed total controls.',
                ]);
            }

            $status = (int) $input['passed_control_count'] === (int) $input['control_count']
                && (int) $input['exception_count'] === 0
                    ? 'attested'
                    : 'conditional';
            $id = (string) Str::uuid7();
            DB::table('compliance_attestations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'attestation_key_hash' => $attestationKeyHash,
                'framework_key' => $input['framework_key'],
                'scope_checksum' => $input['scope_checksum'],
                'evidence_bundle_checksum' => $input['evidence_bundle_checksum'],
                'control_count' => $input['control_count'],
                'passed_control_count' => $input['passed_control_count'],
                'exception_count' => $input['exception_count'],
                'status' => $status,
                'attested_by_hash' => SecurityEvidence::actorHash($actor),
                'attested_at' => $input['attested_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.compliance.attestation.recorded',
                'compliance_attestation',
                $id,
                ['status' => $status, 'framework_key' => $input['framework_key'], 'evidence_bundle_checksum' => $input['evidence_bundle_checksum']],
            );

            return [
                'attestation' => DB::table('compliance_attestations')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
