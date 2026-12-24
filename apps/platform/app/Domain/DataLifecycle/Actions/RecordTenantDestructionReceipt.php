<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordTenantDestructionReceipt
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{receipt:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.destruction.verify');
        $tenantId = $this->tenantContext->tenantId();
        $receiptKeyHash = DataLifecycleEvidence::referenceHash($input['receipt_key']);
        $providerReferenceHash = DataLifecycleEvidence::referenceHash($input['provider_reference']);
        if ($input['executed_by_hash'] === DataLifecycleEvidence::actorHash($actor)) {
            throw ValidationException::withMessages([
                'verified_by' => 'Destruction execution and verification require different actors.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $receiptKeyHash,
            $providerReferenceHash,
        ): array {
            $offboarding = DB::table('tenant_offboarding_requests')
                ->where('id', $input['offboarding_request_id'])
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            if (! $offboarding || $offboarding->status !== 'destruction_in_progress') {
                throw ValidationException::withMessages([
                    'offboarding_request_id' => 'Destruction evidence requires a same-tenant runtime transition into destruction.',
                ]);
            }

            $existing = DB::table('tenant_destruction_receipts')
                ->where('tenant_id', $tenantId)
                ->where('receipt_key_hash', $receiptKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->provider_attestation_checksum !== $input['provider_attestation_checksum']) {
                    throw ValidationException::withMessages([
                        'receipt_key' => 'Destruction receipt was replayed with different provider evidence.',
                    ]);
                }

                return ['receipt' => $existing, 'replayed' => true];
            }

            $totalsMatch = (int) $input['expected_key_count'] === (int) $input['destroyed_key_count']
                && (int) $input['expected_object_count'] === (int) $input['destroyed_object_count']
                && (int) $input['expected_record_count'] === (int) $input['destroyed_record_count'];
            $id = (string) Str::uuid7();
            DB::table('tenant_destruction_receipts')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'offboarding_request_id' => $input['offboarding_request_id'],
                'receipt_key_hash' => $receiptKeyHash,
                'provider_reference_hash' => $providerReferenceHash,
                'expected_key_count' => $input['expected_key_count'],
                'destroyed_key_count' => $input['destroyed_key_count'],
                'expected_object_count' => $input['expected_object_count'],
                'destroyed_object_count' => $input['destroyed_object_count'],
                'expected_record_count' => $input['expected_record_count'],
                'destroyed_record_count' => $input['destroyed_record_count'],
                'status' => $totalsMatch ? 'verified' : 'blocked',
                'executed_by_hash' => $input['executed_by_hash'],
                'verified_by_hash' => DataLifecycleEvidence::actorHash($actor),
                'provider_attestation_checksum' => $input['provider_attestation_checksum'],
                'control_totals_checksum' => $input['control_totals_checksum'],
                'destroyed_at' => $input['destroyed_at'],
                'verified_at' => $input['verified_at'],
                'created_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.destruction.receipt_recorded',
                'aggregate_type' => 'tenant_destruction_receipt',
                'aggregate_id' => $id,
                'after' => [
                    'status' => $totalsMatch ? 'verified' : 'blocked',
                    'provider_attestation_checksum' => $input['provider_attestation_checksum'],
                ],
                'occurred_at' => now(),
            ]);

            return [
                'receipt' => DB::table('tenant_destruction_receipts')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
