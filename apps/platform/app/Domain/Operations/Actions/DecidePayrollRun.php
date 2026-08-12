<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\PayrollRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecidePayrollRun
{
    public function handle(User $actor, PayrollRun $run, string $decision): PayrollRun
    {
        Gate::forUser($actor)->authorize('operations.payroll.approve');

        return DB::transaction(function () use ($actor, $decision, $run): PayrollRun {
            $locked = PayrollRun::query()->lockForUpdate()->findOrFail($run->getKey());
            if ($locked->status !== 'review_ready') {
                throw ValidationException::withMessages(['payroll_run' => 'Only a review-ready payroll run may be decided.']);
            }
            if ((string) $locked->prepared_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages(['actor' => 'Maker-checker control requires a different payroll approver.']);
            }

            $approved = $decision === 'approved';
            $locked->update([
                'status' => $approved ? 'approved' : 'rejected',
                'approved_by' => $approved ? $actor->getKey() : null,
                'approved_at' => $approved ? now() : null,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "operations.payroll.{$decision}",
                'aggregate_type' => 'payroll_run',
                'aggregate_id' => $locked->getKey(),
                'after' => ['status' => $locked->status, 'net_minor' => $locked->net_minor],
                'metadata' => ['maker_checker_enforced' => true, 'control_checksum' => $locked->control_checksum],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
