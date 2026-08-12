<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RegisterPrivacyRightsRequest
{
    private const DUE_DAYS = ['GDPR' => 30, 'UK_GDPR' => 30, 'CCPA' => 45, 'PDPL_SA' => 30, 'PDPA_PK' => 30];

    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{request:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.privacy.manage');
        $tenantId = $this->tenantContext->tenantId();
        $requestKeyHash = SecurityEvidence::referenceHash($input['request_key']);
        $subjectReferenceHash = SecurityEvidence::referenceHash($input['subject_reference']);
        $dueAt = CarbonImmutable::parse($input['received_at'])
            ->addDays(self::DUE_DAYS[$input['jurisdiction']] ?? 30);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $requestKeyHash,
            $subjectReferenceHash,
            $dueAt,
        ): array {
            $existing = DB::table('privacy_rights_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->scope_checksum !== $input['scope_checksum']) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Privacy request key was replayed with a different scope.',
                    ]);
                }

                return ['request' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('privacy_rights_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'request_key_hash' => $requestKeyHash,
                'subject_reference_hash' => $subjectReferenceHash,
                'request_type' => $input['request_type'],
                'jurisdiction' => $input['jurisdiction'],
                'lawful_basis_code' => $input['lawful_basis_code'],
                'status' => 'pending_review',
                'identity_evidence_checksum' => $input['identity_evidence_checksum'],
                'scope_checksum' => $input['scope_checksum'],
                'requested_by_hash' => SecurityEvidence::actorHash($actor),
                'due_at' => $dueAt,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.privacy.rights_request.registered',
                'privacy_rights_request',
                $id,
                ['status' => 'pending_review', 'request_type' => $input['request_type'], 'scope_checksum' => $input['scope_checksum']],
            );

            return [
                'request' => DB::table('privacy_rights_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
