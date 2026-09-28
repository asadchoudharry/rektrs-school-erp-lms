<?php

use App\Domain\Finance\Actions\QueueFinanceReceipt;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FinancePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('replays the exact finance receipt request without duplicating audit evidence', function (): void {
    $runtime = runtimeTenantContext('finance-receipt-replay');
    $account = FamilyAccount::query()->create([
        'institution_id' => $runtime['institution_id'],
        'account_number' => 'FAMILY-RECEIPT-001',
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
    ]);
    $payment = FinancePayment::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'family_account_id' => $account->getKey(),
        'receipt_number' => 'REC-RUNTIME-0001',
        'provider' => 'manual_cash',
        'provider_reference' => 'manual-receipt-runtime-0001',
        'channel' => 'cash',
        'currency' => 'PKR',
        'amount_minor' => 25000,
        'unallocated_minor' => 25000,
        'status' => 'posted',
        'received_at' => now(),
        'received_by' => $runtime['actor']->getKey(),
    ]);

    $action = app(QueueFinanceReceipt::class);
    $input = [
        'format' => 'pdf',
        'locale' => 'en',
        'purpose' => 'Family receipt copy',
    ];

    $first = $action->handle($runtime['actor'], $payment, $input);
    $replayed = $action->handle($runtime['actor'], $payment, $input);

    expect($replayed->getKey())->toBe($first->getKey())
        ->and(DB::table('finance_receipt_jobs')->where('finance_payment_id', $payment->getKey())->count())->toBe(1)
        ->and(DB::table('audit_events')
            ->where('action', 'finance.receipt.queued')
            ->where('aggregate_id', $first->getKey())
            ->count())->toBe(1);

    expect(fn () => $action->handle(
        $runtime['actor'],
        $payment,
        [...$input, 'purpose' => 'Changed retry purpose'],
    ))->toThrow(
        ValidationException::class,
        'Receipt replay does not match the original purpose or requester.',
    );
});

it('rejects receipt rendering when the locked payment is no longer posted', function (): void {
    $runtime = runtimeTenantContext('finance-receipt-payment-state');
    $account = FamilyAccount::query()->create([
        'institution_id' => $runtime['institution_id'],
        'account_number' => 'FAMILY-RECEIPT-002',
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
    ]);
    $payment = FinancePayment::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'family_account_id' => $account->getKey(),
        'receipt_number' => 'REC-RUNTIME-0002',
        'provider' => 'manual_cash',
        'provider_reference' => 'manual-receipt-runtime-0002',
        'channel' => 'cash',
        'currency' => 'PKR',
        'amount_minor' => 25000,
        'unallocated_minor' => 25000,
        'status' => 'reversed',
        'received_at' => now(),
        'received_by' => $runtime['actor']->getKey(),
    ]);

    expect(fn () => app(QueueFinanceReceipt::class)->handle(
        $runtime['actor'],
        $payment,
        [
            'format' => 'pdf',
            'locale' => 'en',
            'purpose' => 'Family receipt copy',
        ],
    ))->toThrow(
        ValidationException::class,
        'A receipt can only be rendered from a posted payment in the current institution.',
    );

    expect(DB::table('finance_receipt_jobs')->count())->toBe(0);
});
