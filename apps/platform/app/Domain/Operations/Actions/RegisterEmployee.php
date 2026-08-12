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

final class RegisterEmployee
{
    /** @param array<string, mixed> $input
     * @return array{employee:Employee,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.employees.create');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $context, $input, $institutionId): array {
            $existing = Employee::query()
                ->where('employee_number', trim((string) $input['employee_number']))
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['employee' => $existing, 'replayed' => true];
            }

            $employee = Employee::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'user_id' => $input['user_id'] ?? null,
                'employee_number' => trim((string) $input['employee_number']),
                'display_name' => trim((string) $input['display_name']),
                'department_code' => $input['department_code'],
                'designation_code' => $input['designation_code'],
                'employment_type' => $input['employment_type'],
                'status' => 'onboarding',
                'joined_on' => $input['joined_on'],
                'contact_reference_hash' => $input['contact_reference_hash'] ?? null,
                'document_bundle_checksum' => $input['document_bundle_checksum'] ?? null,
                'metadata' => $input['metadata'] ?? [],
            ]);

            EmploymentLifecycleEvent::query()->create([
                'employee_id' => $employee->getKey(),
                'event_key' => $input['event_key'],
                'from_status' => null,
                'to_status' => 'onboarding',
                'reason_code' => 'employee_registered',
                'evidence_checksum' => $input['evidence_checksum'],
                'recorded_by' => $actor->getKey(),
                'occurred_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.employee.registered',
                'aggregate_type' => 'employee',
                'aggregate_id' => $employee->getKey(),
                'after' => [
                    'employee_number' => $employee->employee_number,
                    'status' => 'onboarding',
                    'employment_type' => $employee->employment_type,
                ],
                'metadata' => ['event_key_hash' => hash('sha256', $input['event_key'])],
                'occurred_at' => now(),
            ]);

            return ['employee' => $employee, 'replayed' => false];
        }, attempts: 3);
    }
}
