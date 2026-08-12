<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\EmployeeLeaveRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideEmployeeLeaveRequest
{
    public function handle(User $actor, EmployeeLeaveRequest $leave, string $decision): EmployeeLeaveRequest
    {
        Gate::forUser($actor)->authorize('operations.leave.decide');
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['leave' => 'Only a pending leave request may be decided.']);
        }
        if ((string) $leave->requested_by === (string) $actor->getKey()) {
            throw ValidationException::withMessages(['actor' => 'Maker-checker requires a different leave approver.']);
        }
        if ($decision === 'approved' && $leave->requested_minutes > $leave->balance_snapshot_minutes) {
            throw ValidationException::withMessages(['balance' => 'Leave cannot exceed the recorded balance snapshot.']);
        }

        return DB::transaction(function () use ($actor, $decision, $leave): EmployeeLeaveRequest {
            $locked = EmployeeLeaveRequest::query()->lockForUpdate()->findOrFail($leave->getKey());
            $locked->update(['status' => $decision, 'decided_by' => $actor->getKey(), 'decided_at' => now()]);
            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "operations.leave.{$decision}",
                'aggregate_type' => 'employee_leave_request',
                'aggregate_id' => $locked->getKey(),
                'after' => ['status' => $decision, 'requested_minutes' => $locked->requested_minutes],
                'metadata' => ['evidence_checksum' => $locked->evidence_checksum],
                'occurred_at' => now(),
            ]);

            return $locked->fresh();
        }, attempts: 3);
    }
}
