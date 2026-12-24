<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\Employee;
use App\Domain\Operations\Models\EmploymentLifecycleEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class TransitionEmploymentLifecycle
{
    private const ALLOWED = [
        'onboarding' => ['active', 'offboarded'],
        'active' => ['leave', 'suspended', 'offboarded'],
        'leave' => ['active', 'offboarded'],
        'suspended' => ['active', 'offboarded'],
        'offboarded' => [],
    ];

    /** @param array<string, mixed> $input
     * @return array{employee:Employee,replayed:bool}
     */
    public function handle(User $actor, Employee $employee, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.employees.transition');

        return DB::transaction(function () use ($actor, $employee, $input): array {
            $existing = EmploymentLifecycleEvent::query()
                ->where('event_key', $input['event_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['employee' => Employee::query()->findOrFail($existing->employee_id), 'replayed' => true];
            }

            $locked = Employee::query()->lockForUpdate()->findOrFail($employee->getKey());
            if (! in_array($input['to_status'], self::ALLOWED[$locked->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'to_status' => "Employment cannot transition from {$locked->status} to {$input['to_status']}.",
                ]);
            }

            $event = EmploymentLifecycleEvent::query()->create([
                'employee_id' => $locked->getKey(),
                'event_key' => $input['event_key'],
                'from_status' => $locked->status,
                'to_status' => $input['to_status'],
                'reason_code' => $input['reason_code'],
                'evidence_checksum' => $input['evidence_checksum'],
                'recorded_by' => $actor->getKey(),
                'occurred_at' => $input['occurred_at'],
            ]);
            $locked->update([
                'status' => $event->to_status,
                'ended_on' => $event->to_status === 'offboarded' ? $event->occurred_at->toDateString() : null,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.employee.transitioned',
                'aggregate_type' => 'employee',
                'aggregate_id' => $locked->getKey(),
                'before' => ['status' => $event->from_status],
                'after' => ['status' => $event->to_status],
                'metadata' => ['reason_code' => $event->reason_code, 'event_key_hash' => hash('sha256', $event->event_key)],
                'occurred_at' => now(),
            ]);

            return ['employee' => $locked->refresh(), 'replayed' => false];
        }, attempts: 3);
    }
}
