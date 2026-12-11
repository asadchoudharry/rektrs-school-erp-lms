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

final class RequestTenantDataExport
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{export:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.export');
        DataLifecyclePolicyCatalog::assertDatasetScopes($input['dataset_scopes']);
        if (now()->diffInHours($input['expires_at'], absolute: true) > DataLifecyclePolicyCatalog::EXPORT_MAX_HOURS) {
            throw ValidationException::withMessages([
                'expires_at' => 'A data export may remain available for at most 72 hours.',
            ]);
        }
        $tenantId = $this->tenantContext->tenantId();
        $exportKeyHash = DataLifecycleEvidence::referenceHash($input['export_key']);
        $requestChecksum = DataLifecycleEvidence::checksum([
            'data_subject_request_id' => $input['data_subject_request_id'] ?? null,
            'purpose_code' => $input['purpose_code'],
            'legal_basis_code' => $input['legal_basis_code'],
            'dataset_scopes' => $input['dataset_scopes'],
            'format' => $input['format'],
            'expires_at' => $input['expires_at'],
        ]);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $exportKeyHash,
            $requestChecksum,
        ): array {
            if (! empty($input['data_subject_request_id'])) {
                $subjectRequest = DB::table('tenant_data_subject_requests')
                    ->where('id', $input['data_subject_request_id'])
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->first();
                if (! $subjectRequest || $subjectRequest->status !== 'identity_verified') {
                    throw ValidationException::withMessages([
                        'data_subject_request_id' => 'Export requires a verified same-tenant data-subject request.',
                    ]);
                }
            }

            $existing = DB::table('tenant_data_export_jobs')
                ->where('tenant_id', $tenantId)
                ->where('export_key_hash', $exportKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->request_checksum !== $requestChecksum) {
                    throw ValidationException::withMessages([
                        'export_key' => 'Export key was replayed with different purpose or scope.',
                    ]);
                }

                return ['export' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_data_export_jobs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'data_subject_request_id' => $input['data_subject_request_id'] ?? null,
                'export_key_hash' => $exportKeyHash,
                'purpose_code' => $input['purpose_code'],
                'legal_basis_code' => $input['legal_basis_code'],
                'dataset_scopes' => json_encode(array_values($input['dataset_scopes']), JSON_THROW_ON_ERROR),
                'format' => $input['format'],
                'status' => 'pending_approval',
                'requested_by_hash' => DataLifecycleEvidence::actorHash($actor),
                'request_checksum' => $requestChecksum,
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.export.requested',
                'aggregate_type' => 'tenant_data_export_job',
                'aggregate_id' => $id,
                'after' => ['status' => 'pending_approval', 'request_checksum' => $requestChecksum],
                'occurred_at' => now(),
            ]);

            return [
                'export' => DB::table('tenant_data_export_jobs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
