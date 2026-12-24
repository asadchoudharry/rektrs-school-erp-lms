<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Actions\DownloadFinanceReceipt;
use App\Domain\Finance\Actions\QueueFinanceReceipt;
use App\Domain\Finance\Contracts\FinanceReceiptRenderer;
use App\Domain\Finance\Models\FamilyAccount;
use App\Domain\Finance\Models\FinancePayment;
use App\Domain\Finance\Models\FinanceReceiptJob;
use App\Domain\Finance\Support\PrivateFinanceReceiptRenderer;
use App\Jobs\Finance\RenderFinanceReceipt;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

it('replays the exact finance receipt request without duplicating audit evidence', function (): void {
    Queue::fake();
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

it('renders a private PDF artifact with SHA-256 through the registered receipt worker', function (): void {
    Storage::fake('local');
    $runtime = runtimeTenantContext('finance-receipt-renderer');
    $job = createReadyFinanceReceiptForTest($runtime, 'RENDER');
    $content = Storage::disk('local')->get($job->artifact_path);
    expect(app(FinanceReceiptRenderer::class))
        ->toBeInstanceOf(PrivateFinanceReceiptRenderer::class)
        ->and($job->status)->toBe('ready')
        ->and($job->artifact_disk)->toBe('local')
        ->and($job->artifact_mime)->toBe('application/pdf')
        ->and(str_starts_with($content, '%PDF-1.4'))->toBeTrue()
        ->and($content)->toContain('Date: 2026-01-02 03:04')
        ->and(strlen($content))->toBe((int) $job->artifact_size_bytes)
        ->and(hash('sha256', $content))->toBe($job->artifact_checksum);
});

it('serves a receipt PDF over the authenticated finance route and records download evidence', function (): void {
    Storage::fake('local');
    $runtime = runtimeTenantContext('finance-receipt-http-download');
    $job = createReadyFinanceReceiptForTest($runtime, 'HTTP');
    $response = $this->withHeaders($runtime['headers'])->get('/api/v1/finance/receipt-jobs/'.$job->getKey().'/artifact');
    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Receipt-SHA256', $job->artifact_checksum);
    $headers = $response->baseResponse->headers;
    expect($headers->hasCacheControlDirective('private'))->toBeTrue()
        ->and($headers->hasCacheControlDirective('no-store'))->toBeTrue()
        ->and((string) $headers->getCacheControlDirective('max-age'))->toBe('0')
        ->and(str_starts_with((string) $response->getContent(), '%PDF-1.4'))->toBeTrue();

    // Request middleware clears the PostgreSQL tenant scope on exit.
    // Reestablish it before inspecting tenant-owned audit evidence.
    activateTestTenantContext($runtime);
    expect(DB::table('audit_events')
        ->where('tenant_id', $runtime['tenant_id'])
        ->where('action', 'finance.receipt.downloaded')
        ->where('aggregate_id', $job->getKey())
        ->count())->toBe(1);
});

it('denies receipt retrieval across tenants and after artifact expiry', function (): void {
    Storage::fake('local');
    $tenantA = runtimeTenantContext('finance-receipt-tenant-a');
    $job = createReadyFinanceReceiptForTest($tenantA, 'TENANTA');
    $tenantB = runtimeTenantContext('finance-receipt-tenant-b');
    $this->withHeaders($tenantB['headers'])->get('/api/v1/finance/receipt-jobs/'.$job->getKey().'/artifact')->assertNotFound();
    activateTestTenantContext($tenantA);
    $job->update(['expires_at' => now()->subMinute()]);
    expect(fn () => app(DownloadFinanceReceipt::class)->handle($tenantA['actor'], $job->getKey()))->toThrow(HttpException::class);
});

it('rejects a receipt artifact whose stored bytes no longer match its checksum', function (): void {
    Storage::fake('local');
    $runtime = runtimeTenantContext('finance-receipt-tamper');
    $job = createReadyFinanceReceiptForTest($runtime, 'TAMPER');
    Storage::disk('local')->put($job->artifact_path, '%PDF-tampered');
    expect(fn () => app(DownloadFinanceReceipt::class)->handle($runtime['actor'], $job->getKey()))->toThrow(HttpException::class);
});

/** @param array<string, mixed> $runtime */
function createReadyFinanceReceiptForTest(array $runtime, string $suffix): FinanceReceiptJob
{
    Queue::fake();
    $account = FamilyAccount::query()->create([
        'institution_id' => $runtime['institution_id'],
        'account_number' => 'FAMILY-RECEIPT-'.$suffix,
        'currency' => 'PKR',
        'status' => 'active',
        'credit_limit_minor' => 0,
    ]);
    $payment = FinancePayment::query()->create([
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'family_account_id' => $account->getKey(),
        'receipt_number' => 'REC-RENDER-'.$suffix,
        'provider' => 'manual_cash',
        'provider_reference' => 'manual-receipt-render-'.$suffix,
        'channel' => 'cash',
        'currency' => 'PKR',
        'amount_minor' => 25000,
        'unallocated_minor' => 25000,
        'status' => 'posted',
        'received_at' => '2026-01-02 03:04:00',
        'received_by' => $runtime['actor']->getKey(),
    ]);
    $job = app(QueueFinanceReceipt::class)->handle($runtime['actor'], $payment, [
        'format' => 'pdf',
        'locale' => 'en',
        'purpose' => 'Family receipt print test',
    ]);
    (new RenderFinanceReceipt($runtime['tenant_id'], $runtime['institution_id'], $runtime['campus_id'], $job->getKey()))
        ->handle(app(TenantContext::class), app(PostgresTenantScope::class), app(FinanceReceiptRenderer::class));
    activateTestTenantContext($runtime);

    return $job->refresh();
}
