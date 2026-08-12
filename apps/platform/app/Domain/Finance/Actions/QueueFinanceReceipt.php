<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FinancePayment;
use App\Domain\Finance\Models\FinanceReceiptJob;
use App\Jobs\Finance\RenderFinanceReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class QueueFinanceReceipt
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, FinancePayment $payment, array $input): FinanceReceiptJob
    {
        Gate::forUser($actor)->authorize('finance.receipts.generate');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        if ($payment->status !== 'posted') {
            throw ValidationException::withMessages(['payment' => 'A receipt can only be rendered from a posted payment.']);
        }
        if (trim((string) $input['purpose']) === '') {
            throw ValidationException::withMessages(['purpose' => 'A receipt-rendering purpose is required.']);
        }

        return DB::transaction(function () use ($actor, $context, $input, $institutionId, $payment): FinanceReceiptJob {
            $job = FinanceReceiptJob::query()->firstOrCreate(
                [
                    'finance_payment_id' => $payment->getKey(),
                    'format' => $input['format'],
                    'locale' => $input['locale'] ?? 'en',
                ],
                [
                    'institution_id' => $institutionId,
                    'campus_id' => $context->campusId(),
                    'purpose' => $input['purpose'],
                    'status' => 'queued',
                    'expires_at' => now()->addHours(24),
                    'requested_by' => $actor->getKey(),
                ],
            );

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'finance.receipt.queued',
                'aggregate_type' => 'finance_receipt_job',
                'aggregate_id' => $job->getKey(),
                'after' => [
                    'finance_payment_id' => $payment->getKey(),
                    'format' => $job->format,
                    'status' => $job->status,
                    'expires_at' => $job->expires_at?->toIso8601String(),
                ],
                'metadata' => ['purpose' => $job->purpose],
                'occurred_at' => now(),
            ]);

            RenderFinanceReceipt::dispatch(
                $context->tenantId(),
                $institutionId,
                $context->campusId(),
                $job->getKey(),
            )->afterCommit();

            return $job;
        }, attempts: 3);
    }
}
