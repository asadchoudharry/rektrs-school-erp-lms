<?php

namespace App\Domain\PlatformOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformOperations\Support\OperationsEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordRestoreVerification
{
    private const MAX_RPO_SECONDS = 300;

    private const MAX_RTO_SECONDS = 1800;

    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{verification:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.operations.restore.verify');
        $tenantId = $this->tenantContext->tenantId();
        $verificationKeyHash = OperationsEvidence::referenceHash($input['verification_key']);
        $verifiedByHash = OperationsEvidence::actorHash($actor);
        if ($verifiedByHash === $input['executed_by_hash']) {
            throw ValidationException::withMessages([
                'executed_by_hash' => 'Restore execution and verification require different actors.',
            ]);
        }

        $controlTotalsMatch = (bool) $input['control_totals_match']
            && (int) $input['source_row_count'] === (int) $input['restored_row_count'];
        $status = $controlTotalsMatch
            && (int) $input['measured_rpo_seconds'] <= self::MAX_RPO_SECONDS
            && (int) $input['measured_rto_seconds'] <= self::MAX_RTO_SECONDS
                ? 'verified'
                : 'blocked';

        return DB::transaction(function () use (
            $actor,
            $tenantId,
            $input,
            $verificationKeyHash,
            $verifiedByHash,
            $controlTotalsMatch,
            $status,
        ): array {
            $existing = DB::table('operations_restore_verifications')
                ->where('tenant_id', $tenantId)
                ->where('verification_key_hash', $verificationKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->evidence_checksum !== $input['evidence_checksum']) {
                    throw ValidationException::withMessages([
                        'verification_key' => 'Restore verification was replayed with different evidence.',
                    ]);
                }

                return ['verification' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('operations_restore_verifications')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'verification_key_hash' => $verificationKeyHash,
                'backup_reference_hash' => OperationsEvidence::referenceHash($input['backup_reference']),
                'restore_environment_hash' => OperationsEvidence::referenceHash($input['restore_environment_reference']),
                'source_row_count' => $input['source_row_count'],
                'restored_row_count' => $input['restored_row_count'],
                'measured_rpo_seconds' => $input['measured_rpo_seconds'],
                'measured_rto_seconds' => $input['measured_rto_seconds'],
                'control_totals_match' => $controlTotalsMatch,
                'status' => $status,
                'executed_by_hash' => $input['executed_by_hash'],
                'verified_by_hash' => $verifiedByHash,
                'control_totals_checksum' => $input['control_totals_checksum'],
                'evidence_checksum' => $input['evidence_checksum'],
                'restored_at' => $input['restored_at'],
                'verified_at' => $input['verified_at'],
                'created_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.operations.restore.verified',
                'aggregate_type' => 'operations_restore_verification',
                'aggregate_id' => $id,
                'after' => [
                    'status' => $status,
                    'control_totals_match' => $controlTotalsMatch,
                    'evidence_checksum' => $input['evidence_checksum'],
                ],
                'occurred_at' => now(),
            ]);

            return [
                'verification' => DB::table('operations_restore_verifications')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
