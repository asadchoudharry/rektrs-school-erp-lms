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
        $tenantId = $context->tenantId();
        $format = (string) $input['format'];
        $locale = (string) ($input['locale'] ?? 'en');
        $purpose = trim((string) $input['purpose']);

        if ($purpose === '') {
            throw ValidationException::withMessages(['purpose' => 'A receipt-rendering purpose is required.']);
        }

        return DB::transaction(function () use (
            $actor,
            $context,
            $format,
            $institutionId,
            $locale,
            $payment,
            $purpose,
            $tenantId,
        ): FinanceReceiptJob {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["finance-receipt:{$tenantId}:{$payment->getKey()}:{$format}:{$locale}"],
            );

            $lockedPayment = FinancePayment::query()
                ->whereKey($payment->getKey())
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->first();

            if ($lockedPayment === null || $lockedPayment->status !== 'posted') {
                throw ValidationException::withMessages([
                    'payment' => 'A receipt can only be rendered from a posted payment in the current institution.',
                ]);
            }

            $existing = FinanceReceiptJob::query()
                ->where('finance_payment_id', $lockedPayment->getKey())
                ->where('format', $format)
                ->where('locale', $locale)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if (
                    $existing->purpose !== $purpose
                    || (string) $existing->requested_by !== (string) $actor->getKey()
                ) {
                    throw ValidationException::withMessages([
                        'receipt' => 'Receipt replay does not match the original purpose or requester.',
                    ]);
                }

                return $existing->refresh();
            }

            $job = FinanceReceiptJob::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'finance_payment_id' => $lockedPayment->getKey(),
                'format' => $format,
                'locale' => $locale,
                'purpose' => $purpose,
                'status' => 'queued',
                'expires_at' => now()->addHours(24),
                'requested_by' => $actor->getKey(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'finance.receipt.queued',
                'aggregate_type' => 'finance_receipt_job',
                'aggregate_id' => $job->getKey(),
                'after' => [
                    'finance_payment_id' => $lockedPayment->getKey(),
                    'format' => $job->format,
                    'status' => $job->status,
                    'expires_at' => $job->expires_at?->toIso8601String(),
                ],
                'metadata' => ['purpose' => $job->purpose],
                'occurred_at' => now(),
            ]);

            RenderFinanceReceipt::dispatch(
                $tenantId,
                $institutionId,
                $context->campusId(),
                $job->getKey(),
            )->afterCommit();

            return $job;
        }, attempts: 3);
    }
}
