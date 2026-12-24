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
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Payroll decision must be approved or rejected.']);
        }

        return DB::transaction(function () use ($actor, $decision, $run): PayrollRun {
            $locked = PayrollRun::query()->lockForUpdate()->findOrFail($run->getKey());
            $targetStatus = $decision;

            if ($locked->status === $targetStatus) {
                $receipt = AuditEvent::query()
                    ->where('tenant_id', app(TenantContext::class)->tenantId())
                    ->where('action', "operations.payroll.{$decision}")
                    ->where('aggregate_type', 'payroll_run')
                    ->where('aggregate_id', $locked->getKey())
                    ->where('actor_id', $actor->getKey())
                    ->orderByDesc('occurred_at')
                    ->first();
                $metadata = $receipt?->getAttribute('metadata');
                $recordedChecksum = is_array($metadata)
                    ? ($metadata['control_checksum'] ?? null)
                    : null;

                if (is_string($recordedChecksum) && hash_equals($recordedChecksum, (string) $locked->control_checksum)) {
                    return $locked->refresh();
                }

                throw ValidationException::withMessages([
                    'payroll_run' => 'Payroll decision replay does not match the original approver or control evidence.',
                ]);
            }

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
                'metadata' => [
                    'maker_checker_enforced' => true,
                    'control_checksum' => $locked->control_checksum,
                ],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
