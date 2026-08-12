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

final class SubmitTenantDataSubjectRequest
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{request:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.manage');
        if (! in_array($input['request_type'], DataLifecyclePolicyCatalog::REQUEST_TYPES, true)) {
            throw ValidationException::withMessages(['request_type' => 'Unsupported data-subject request type.']);
        }
        if (! in_array($input['jurisdiction'], DataLifecyclePolicyCatalog::JURISDICTIONS, true)) {
            throw ValidationException::withMessages(['jurisdiction' => 'Unsupported data-subject jurisdiction.']);
        }
        $tenantId = $this->tenantContext->tenantId();
        $requestKeyHash = DataLifecycleEvidence::referenceHash($input['request_key']);
        $subjectHash = DataLifecycleEvidence::referenceHash($input['subject_reference']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $requestKeyHash, $subjectHash): array {
            $existing = DB::table('tenant_data_subject_requests')
                ->where('tenant_id', $tenantId)
                ->where('request_key_hash', $requestKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->verification_evidence_checksum !== $input['verification_evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Data-subject request was replayed with different verification evidence.',
                    ]);
                }

                return ['request' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_subject_requests')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'request_key_hash' => $requestKeyHash,
                'request_type' => $input['request_type'],
                'jurisdiction' => $input['jurisdiction'],
                'subject_reference_hash' => $subjectHash,
                'verification_evidence_checksum' => $input['verification_evidence_checksum'],
                'status' => 'identity_verified',
                'received_at' => $input['received_at'],
                'due_at' => $input['due_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.subject_request.received',
                'aggregate_type' => 'tenant_data_subject_request',
                'aggregate_id' => $id,
                'after' => ['request_type' => $input['request_type'], 'status' => 'identity_verified'],
                'occurred_at' => now(),
            ]);

            return [
                'request' => DB::table('tenant_data_subject_requests')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
