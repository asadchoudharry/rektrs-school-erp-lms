<?php

namespace App\Domain\DataLifecycle\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveTenantOffboarding
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $requestId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.data_lifecycle.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $requestId, $approvalChecksum): object {
            $request = DB::table('tenant_offboarding_requests')
                ->where('id', $requestId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            abort_unless($request, 404);
            if ($request->status === 'approved_for_suspension') {
                return $request;
            }
            $activeHoldCount = DB::table('tenant_legal_holds')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->count();
            if ($request->status !== 'pending_approval' || $activeHoldCount > 0) {
                throw ValidationException::withMessages([
                    'status' => 'Offboarding cannot be approved while legal holds or other blockers remain.',
                ]);
            }
            if (! $request->final_export_id) {
                throw ValidationException::withMessages([
                    'final_export_id' => 'A separately approved final export is required before suspension approval.',
                ]);
            }

            $actorHash = DataLifecycleEvidence::actorHash($actor);
            if ($actorHash === $request->requested_by_hash) {
                throw ValidationException::withMessages([
                    'approval' => 'Offboarding request and approval require different actors.',
                ]);
            }

            DB::table('tenant_offboarding_requests')->where('id', $requestId)->update([
                'status' => 'approved_for_suspension',
                'active_legal_hold_count' => 0,
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.data_lifecycle.offboarding.approved',
                'aggregate_type' => 'tenant_offboarding_request',
                'aggregate_id' => $requestId,
                'before' => ['status' => 'pending_approval'],
                'after' => ['status' => 'approved_for_suspension', 'approval_evidence_checksum' => $approvalChecksum],
                'occurred_at' => now(),
            ]);

            return DB::table('tenant_offboarding_requests')->where('id', $requestId)->first();
        }, attempts: 3);
    }
}
