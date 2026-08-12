<?php

namespace App\Domain\Finance\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FinanceAccountingPeriod;
use App\Domain\Finance\Models\FinanceLedgerEntry;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CloseFinanceAccountingPeriod
{
    public function request(User $actor, FinanceAccountingPeriod $period): FinanceAccountingPeriod
    {
        Gate::forUser($actor)->authorize('finance.accounting_periods.request_close');

        return DB::transaction(function () use ($actor, $period): FinanceAccountingPeriod {
            $locked = FinanceAccountingPeriod::query()->lockForUpdate()->findOrFail($period->getKey());
            if ($locked->status !== 'open') {
                throw ValidationException::withMessages(['period' => 'Only an open accounting period may enter close review.']);
            }

            $pendingGatewayEvents = DB::table('payment_gateway_events')
                ->whereIn('status', ['received', 'verified'])
                ->whereBetween('received_at', [$locked->starts_on->startOfDay(), $locked->ends_on->endOfDay()])
                ->exists();
            $pendingOutbox = DB::table('finance_outbox')
                ->where('status', 'pending')
                ->whereBetween('created_at', [$locked->starts_on->startOfDay(), $locked->ends_on->endOfDay()])
                ->exists();

            if ($pendingGatewayEvents || $pendingOutbox) {
                throw ValidationException::withMessages([
                    'period' => 'Gateway events and finance outbox must be fully resolved before close review.',
                ]);
            }

            $controls = FinanceLedgerEntry::query()
                ->whereBetween('posted_at', [$locked->starts_on->startOfDay(), $locked->ends_on->endOfDay()])
                ->selectRaw('COALESCE(SUM(debit_minor), 0) AS debit_minor')
                ->selectRaw('COALESCE(SUM(credit_minor), 0) AS credit_minor')
                ->firstOrFail();

            $openReceivable = (int) DB::table('finance_documents')
                ->whereBetween('issued_on', [$locked->starts_on, $locked->ends_on])
                ->sum('open_minor');

            $locked->update([
                'status' => 'close_review',
                'debit_control_minor' => (int) $controls->debit_minor,
                'credit_control_minor' => (int) $controls->credit_minor,
                'open_receivable_minor' => $openReceivable,
                'control_evidence' => [
                    'gateway_events_pending' => false,
                    'outbox_pending' => false,
                    'control_generated_at' => now()->toIso8601String(),
                ],
                'close_requested_by' => $actor->getKey(),
                'close_requested_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }

    public function decide(User $actor, FinanceAccountingPeriod $period, string $decision): FinanceAccountingPeriod
    {
        Gate::forUser($actor)->authorize('finance.accounting_periods.close');

        return DB::transaction(function () use ($actor, $decision, $period): FinanceAccountingPeriod {
            $locked = FinanceAccountingPeriod::query()->lockForUpdate()->findOrFail($period->getKey());
            if ($locked->status !== 'close_review') {
                throw ValidationException::withMessages(['period' => 'The accounting period is not awaiting close approval.']);
            }
            if ((string) $locked->close_requested_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different accounting-period closer.',
                ]);
            }

            $status = $decision === 'approved' ? 'closed' : 'open';
            $locked->update([
                'status' => $status,
                'closed_by' => $decision === 'approved' ? $actor->getKey() : null,
                'closed_at' => $decision === 'approved' ? now() : null,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $locked->tenant_id,
                'actor_id' => $actor->getKey(),
                'action' => 'finance.accounting_period.decided',
                'aggregate_type' => 'finance_accounting_period',
                'aggregate_id' => $locked->getKey(),
                'after' => [
                    'status' => $status,
                    'debit_control_minor' => $locked->debit_control_minor,
                    'credit_control_minor' => $locked->credit_control_minor,
                    'open_receivable_minor' => $locked->open_receivable_minor,
                ],
                'metadata' => ['period_code' => $locked->period_code],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
