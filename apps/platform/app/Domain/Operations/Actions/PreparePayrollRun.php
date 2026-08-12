<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\Employee;
use App\Domain\Operations\Models\PayrollEntry;
use App\Domain\Operations\Models\PayrollPeriod;
use App\Domain\Operations\Models\PayrollRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PreparePayrollRun
{
    /** @param array<string, mixed> $input
     * @return array{run:PayrollRun,replayed:bool}
     */
    public function handle(User $actor, PayrollPeriod $period, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.payroll.prepare');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        if ($period->status !== 'open') {
            throw ValidationException::withMessages(['period' => 'Only an open payroll period may be prepared.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $institutionId, $period): array {
            $existing = PayrollRun::query()
                ->where('run_key', $input['run_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['run' => $existing, 'replayed' => true];
            }

            $employeeIds = collect($input['entries'])->pluck('employee_id');
            if ($employeeIds->unique()->count() !== $employeeIds->count()) {
                throw ValidationException::withMessages(['entries' => 'Each employee may appear only once in a payroll run.']);
            }
            $eligible = Employee::query()
                ->whereIn('id', $employeeIds)
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->count();
            if ($eligible !== $employeeIds->count()) {
                throw ValidationException::withMessages(['entries' => 'Every payroll entry requires an active employee in this institution.']);
            }

            $gross = 0;
            $deductions = 0;
            $net = 0;
            foreach ($input['entries'] as $entry) {
                if ($entry['gross_minor'] - $entry['deduction_minor'] !== $entry['net_minor']) {
                    throw ValidationException::withMessages(['entries' => 'Net pay must equal gross pay minus deductions.']);
                }
                $gross += $entry['gross_minor'];
                $deductions += $entry['deduction_minor'];
                $net += $entry['net_minor'];
            }

            $canonical = json_encode($input['entries'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $run = PayrollRun::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'payroll_period_id' => $period->getKey(),
                'run_key' => $input['run_key'],
                'status' => 'review_ready',
                'gross_minor' => $gross,
                'deduction_minor' => $deductions,
                'net_minor' => $net,
                'employee_count' => count($input['entries']),
                'input_checksum' => $input['input_checksum'],
                'control_checksum' => hash('sha256', $canonical),
                'prepared_by' => $actor->getKey(),
            ]);

            foreach ($input['entries'] as $entry) {
                PayrollEntry::query()->create([
                    'payroll_run_id' => $run->getKey(),
                    'employee_id' => $entry['employee_id'],
                    'gross_minor' => $entry['gross_minor'],
                    'deduction_minor' => $entry['deduction_minor'],
                    'net_minor' => $entry['net_minor'],
                    'earning_lines' => $entry['earning_lines'] ?? [],
                    'deduction_lines' => $entry['deduction_lines'] ?? [],
                    'calculation_checksum' => $entry['calculation_checksum'],
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.payroll.prepared',
                'aggregate_type' => 'payroll_run',
                'aggregate_id' => $run->getKey(),
                'after' => [
                    'status' => 'review_ready',
                    'employee_count' => $run->employee_count,
                    'gross_minor' => $gross,
                    'deduction_minor' => $deductions,
                    'net_minor' => $net,
                ],
                'metadata' => ['control_checksum' => $run->control_checksum],
                'occurred_at' => now(),
            ]);

            return ['run' => $run, 'replayed' => false];
        }, attempts: 3);
    }
}
