<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\HostelLeaveRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideHostelLeaveRequest
{
    public function handle(User $actor, HostelLeaveRequest $leave, string $decision): HostelLeaveRequest
    {
        Gate::forUser($actor)->authorize('operations.hostel.leave.decide');
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['leave' => 'Only a pending hostel leave may be decided.']);
        }
        if ((string) $leave->requested_by === (string) $actor->getKey()) {
            throw ValidationException::withMessages(['actor' => 'Maker-checker requires a different hostel leave approver.']);
        }

        return DB::transaction(function () use ($actor, $decision, $leave): HostelLeaveRequest {
            $locked = HostelLeaveRequest::query()->lockForUpdate()->findOrFail($leave->getKey());
            $locked->update(['status' => $decision, 'decided_by' => $actor->getKey(), 'decided_at' => now()]);
            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "operations.hostel.leave_{$decision}",
                'aggregate_type' => 'hostel_leave_request',
                'aggregate_id' => $locked->getKey(),
                'after' => ['status' => $decision, 'returns_at' => $locked->returns_at],
                'metadata' => ['guardian_evidence_hash' => $locked->guardian_evidence_hash],
                'occurred_at' => now(),
            ]);

            return $locked->fresh();
        }, attempts: 3);
    }
}
