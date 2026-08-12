<?php

namespace App\Domain\PlatformSecurity\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\PlatformSecurity\Support\SecurityEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordPlatformSecurityReconciliation
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{run:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.security.reconcile');
        $tenantId = $this->tenantContext->tenantId();
        $runKeyHash = SecurityEvidence::referenceHash($input['run_key']);

        return DB::transaction(function () use ($actor, $tenantId, $input, $runKeyHash): array {
            $existing = DB::table('security_reconciliation_runs')
                ->where('tenant_id', $tenantId)
                ->where('run_key_hash', $runKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->report_checksum !== $input['report_checksum']) {
                    throw ValidationException::withMessages([
                        'run_key' => 'Security reconciliation was replayed with a different report.',
                    ]);
                }

                return ['run' => $existing, 'replayed' => true];
            }

            $componentTotal = (int) $input['policy_count']
                + (int) $input['rights_request_count']
                + (int) $input['key_rotation_count']
                + (int) $input['vendor_assessment_count']
                + (int) $input['finding_count']
                + (int) $input['attestation_count']
                + (int) $input['audit_receipt_count'];
            $status = (int) $input['source_row_count'] === (int) $input['target_row_count']
                && $componentTotal === (int) $input['target_row_count']
                && (int) $input['blocking_item_count'] === 0
                    ? 'passed'
                    : 'blocked';
            $id = (string) Str::uuid7();
            DB::table('security_reconciliation_runs')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'run_key_hash' => $runKeyHash,
                'source_system' => $input['source_system'],
                'source_checksum' => $input['source_checksum'],
                'source_row_count' => $input['source_row_count'],
                'target_row_count' => $input['target_row_count'],
                'policy_count' => $input['policy_count'],
                'rights_request_count' => $input['rights_request_count'],
                'key_rotation_count' => $input['key_rotation_count'],
                'vendor_assessment_count' => $input['vendor_assessment_count'],
                'finding_count' => $input['finding_count'],
                'attestation_count' => $input['attestation_count'],
                'audit_receipt_count' => $input['audit_receipt_count'],
                'blocking_item_count' => $input['blocking_item_count'],
                'status' => $status,
                'report_checksum' => $input['report_checksum'],
                'reconciled_at' => $input['reconciled_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            SecurityEvidence::recordReceipt(
                $tenantId,
                $actor,
                'platform.security.reconciliation.recorded',
                'security_reconciliation_run',
                $id,
                ['status' => $status, 'report_checksum' => $input['report_checksum']],
            );

            return [
                'run' => DB::table('security_reconciliation_runs')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
