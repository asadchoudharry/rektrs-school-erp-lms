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

final class PlaceTenantLegalHold
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{hold:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.manage');
        $tenantId = $this->tenantContext->tenantId();
        $holdKeyHash = DataLifecycleEvidence::referenceHash($input['hold_key']);
        $recordReferenceHash = DataLifecycleEvidence::referenceHash($input['record_reference']);
        $checksum = DataLifecycleEvidence::checksum([
            'scope_type' => $input['scope_type'],
            'record_reference_hash' => $recordReferenceHash,
            'reason_code' => $input['reason_code'],
            'expires_at' => $input['expires_at'] ?? null,
            'evidence_checksum' => $input['evidence_checksum'],
        ]);

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $holdKeyHash,
            $recordReferenceHash,
            $checksum,
        ): array {
            $existing = DB::table('tenant_legal_holds')
                ->where('tenant_id', $tenantId)
                ->where('hold_key_hash', $holdKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'hold_key' => 'Legal-hold key was replayed with different evidence.',
                    ]);
                }

                return ['hold' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('tenant_legal_holds')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'hold_key_hash' => $holdKeyHash,
                'scope_type' => $input['scope_type'],
                'record_reference_hash' => $recordReferenceHash,
                'reason_code' => $input['reason_code'],
                'status' => 'active',
                'placed_by_hash' => DataLifecycleEvidence::actorHash($actor),
                'evidence_checksum' => $input['evidence_checksum'],
                'placed_at' => $input['placed_at'],
                'expires_at' => $input['expires_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.legal_hold.placed',
                'aggregate_type' => 'tenant_legal_hold',
                'aggregate_id' => $id,
                'after' => ['status' => 'active', 'scope_type' => $input['scope_type'], 'receipt_checksum' => $checksum],
                'occurred_at' => now(),
            ]);

            return ['hold' => DB::table('tenant_legal_holds')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }
}
