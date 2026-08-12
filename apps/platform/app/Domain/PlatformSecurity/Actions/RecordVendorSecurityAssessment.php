<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordVendorSecurityAssessment
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{assessment:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.vendors.assess');
        $tenantId = $this->tenantContext->tenantId();
        $assessmentKeyHash = SecurityEvidence::referenceHash($input['assessment_key']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $assessmentKeyHash): array {
            $existing = DB::table('vendor_security_assessments')
                ->where('tenant_id', $tenantId)
                ->where('assessment_key_hash', $assessmentKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'assessment_key' => 'Vendor assessment was replayed with different evidence.',
                    ]);
                }

                return ['assessment' => $existing, 'replayed' => true];
            }

            $risk = (int) $input['critical_finding_count'] > 0
                ? 'critical'
                : ((int) $input['high_finding_count'] > 0
                    ? 'high'
                    : ((int) $input['medium_finding_count'] > 0 ? 'medium' : 'low'));
            $status = $risk === 'critical'
                ? 'blocked'
                : ($risk === 'high' ? 'approved_with_conditions' : 'approved');
            $frameworks = array_values(array_unique($input['assurance_frameworks']));
            sort($frameworks);
            $id = (string) Str::uuid7();
            DB::table('vendor_security_assessments')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'assessment_key_hash' => $assessmentKeyHash,
                'vendor_reference_hash' => SecurityEvidence::referenceHash($input['vendor_reference']),
                'service_category' => $input['service_category'],
                'data_access_level' => $input['data_access_level'],
                'processing_region' => $input['processing_region'],
                'assurance_frameworks' => json_encode($frameworks, JSON_THROW_ON_ERROR),
                'critical_finding_count' => $input['critical_finding_count'],
                'high_finding_count' => $input['high_finding_count'],
                'medium_finding_count' => $input['medium_finding_count'],
                'residual_risk' => $risk,
                'status' => $status,
                'subprocessor_checksum' => $input['subprocessor_checksum'],
                'dpa_checksum' => $input['dpa_checksum'],
                'evidence_checksum' => $input['evidence_checksum'],
                'assessed_by_hash' => SecurityEvidence::actorHash($actor),
                'assessed_at' => $input['assessed_at'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.vendor_assessment.recorded',
                'vendor_security_assessment',
                $id,
                ['status' => $status, 'residual_risk' => $risk, 'evidence_checksum' => $input['evidence_checksum']],
            );

            return [
                'assessment' => DB::table('vendor_security_assessments')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
