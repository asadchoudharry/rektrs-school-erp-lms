<?php

namespace App\Domain\PlatformOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\PlatformOperations\Support\OperationsEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ApproveOperationalRunbook
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(User $actor, string $requestId, string $approvalChecksum): object
    {
        Gate::forUser($actor)->authorize('platform.operations.actions.approve');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $requestId, $approvalChecksum): object {
            $request = DB::table('operations_action_requests')
                ->where('id', $requestId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();
            abort_unless($request, 404);
            if ($request->status === 'approved_for_execution') {
                return $request;
            }
            if ($request->status !== 'pending_approval' || now()->greaterThanOrEqualTo($request->expires_at)) {
                throw ValidationException::withMessages([
                    'status' => 'Only an unexpired pending runbook request can be approved.',
                ]);
            }

            $actorHash = OperationsEvidence::actorHash($actor);
            if ($request->requested_by_hash === $actorHash) {
                throw ValidationException::withMessages([
                    'approval' => 'Runbook request and approval require different actors.',
                ]);
            }

            DB::table('operations_action_requests')->where('id', $requestId)->update([
                'status' => 'approved_for_execution',
                'approved_by_hash' => $actorHash,
                'approval_evidence_checksum' => $approvalChecksum,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.operations.runbook.approved',
                'aggregate_type' => 'operations_action_request',
                'aggregate_id' => $requestId,
                'before' => ['status' => 'pending_approval'],
                'after' => [
                    'status' => 'approved_for_execution',
                    'approval_evidence_checksum' => $approvalChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return DB::table('operations_action_requests')->where('id', $requestId)->first();
        }, attempts: 3);
    }
}
