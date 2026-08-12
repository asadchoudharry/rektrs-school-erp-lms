<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FeeConcession;
use App\Domain\Finance\Models\FinanceDocument;
use App\Domain\Finance\Models\FinanceLedgerEntry;
use App\Domain\Finance\Models\FinancePayment;
use App\Domain\Finance\Models\FinanceRefund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class DecideFinanceAdjustment
{
    public function decideConcession(
        User $actor,
        FeeConcession $concession,
        string $decision,
    ): FeeConcession {
        Gate::forUser($actor)->authorize('finance.concessions.decide');

        return DB::transaction(function () use ($actor, $concession, $decision): FeeConcession {
            $locked = FeeConcession::query()->lockForUpdate()->findOrFail($concession->getKey());
            $this->guardDecision($actor, $locked->requested_by, $locked->status, $decision);

            if ($decision === 'approved') {
                $document = FinanceDocument::query()->lockForUpdate()->findOrFail($locked->finance_document_id);
                if ($locked->amount_minor > $document->open_minor) {
                    throw ValidationException::withMessages(['amount_minor' => 'Concession exceeds the open document balance.']);
                }
                $document->decrement('open_minor', $locked->amount_minor);
                FinanceLedgerEntry::query()->create([
                    'family_account_id' => $locked->family_account_id,
                    'finance_document_id' => $document->getKey(),
                    'entry_number' => "CONC-{$locked->getKey()}",
                    'entry_type' => 'concession',
                    'debit_minor' => 0,
                    'credit_minor' => $locked->amount_minor,
                    'currency' => $document->currency,
                    'reference_type' => FeeConcession::class,
                    'reference_id' => $locked->getKey(),
                    'description' => $locked->reason,
                    'posted_at' => now(),
                    'posted_by' => $actor->getKey(),
                ]);
            }

            $locked->forceFill([
                'status' => $decision,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
            ])->save();
            $this->audit($actor, 'finance.concession.decided', 'fee_concession', $locked->getKey(), $decision);

            return $locked->refresh();
        });
    }

    public function decideRefund(User $actor, FinanceRefund $refund, string $decision): FinanceRefund
    {
        Gate::forUser($actor)->authorize('finance.refunds.decide');

        return DB::transaction(function () use ($actor, $decision, $refund): FinanceRefund {
            $locked = FinanceRefund::query()->lockForUpdate()->findOrFail($refund->getKey());
            $this->guardDecision($actor, $locked->requested_by, $locked->status, $decision);
            $payment = FinancePayment::query()->lockForUpdate()->findOrFail($locked->finance_payment_id);
            $approvedRefunds = FinanceRefund::query()
                ->where('finance_payment_id', $payment->getKey())
                ->where('status', 'approved')
                ->sum('amount_minor');

            if ($decision === 'approved' && $approvedRefunds + $locked->amount_minor > $payment->amount_minor) {
                throw ValidationException::withMessages(['amount_minor' => 'Refund exceeds the refundable payment balance.']);
            }

            if ($decision === 'approved') {
                FinanceLedgerEntry::query()->create([
                    'family_account_id' => $payment->family_account_id,
                    'entry_number' => "REF-{$locked->getKey()}",
                    'entry_type' => 'refund',
                    'debit_minor' => $locked->amount_minor,
                    'credit_minor' => 0,
                    'currency' => $payment->currency,
                    'reference_type' => FinanceRefund::class,
                    'reference_id' => $locked->getKey(),
                    'description' => $locked->reason,
                    'posted_at' => now(),
                    'posted_by' => $actor->getKey(),
                ]);
            }

            $locked->forceFill([
                'status' => $decision,
                'decided_by' => $actor->getKey(),
                'decided_at' => now(),
            ])->save();
            $this->audit($actor, 'finance.refund.decided', 'finance_refund', $locked->getKey(), $decision);

            return $locked->refresh();
        });
    }

    private function guardDecision(User $actor, ?string $requesterId, string $status, string $decision): void
    {
        if ($status !== 'pending' || ! in_array($decision, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Only pending adjustments may be approved or rejected.']);
        }
        if ($requesterId === $actor->getKey()) {
            throw ValidationException::withMessages([
                'actor' => 'Maker-checker control requires a different adjustment approver.',
            ]);
        }
    }

    private function audit(User $actor, string $action, string $type, string $id, string $decision): void
    {
        AuditEvent::query()->create([
            'tenant_id' => app(TenantContext::class)->tenantId(),
            'actor_id' => $actor->getKey(),
            'action' => $action,
            'aggregate_type' => $type,
            'aggregate_id' => $id,
            'after' => ['status' => $decision],
            'metadata' => ['maker_checker_enforced' => true],
        ]);
    }
}
