<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantDataExport
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $exportId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $exportId, $approvalChecksum): object {
            $export = DB::table('tenant_data_export_jobs')
                ->where('id', $exportId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            abort_unless($export, 404);
            if ($export->status === 'approved_for_generation') {
                return $export;
            }
            if ($export->status !== 'pending_approval' || now()->greaterThanOrEqualTo($export->expires_at)) {
                throw ValidationException::withMessages([
                    'status' => 'Only an unexpired pending export can be approved.',
                ]);
            }
            $actorHash = DataLifecycleEvidence::actorHash($actor);
            if ($actorHash === $export->requested_by_hash) {
                throw ValidationException::withMessages([
                    'approval' => 'Data-export request and approval require different actors.',
                ]);
            }

            DB::table('tenant_data_export_jobs')->where('id', $exportId)->update([
                'status' => 'approved_for_generation',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.export.approved',
                'aggregate_type' => 'tenant_data_export_job',
                'aggregate_id' => $exportId,
                'before' => ['status' => 'pending_approval'],
                'after' => ['status' => 'approved_for_generation', 'approval_evidence_checksum' => $approvalChecksum],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_data_export_jobs')->where('id', $exportId)->first();
        }, attempts: 3);
    }
}
