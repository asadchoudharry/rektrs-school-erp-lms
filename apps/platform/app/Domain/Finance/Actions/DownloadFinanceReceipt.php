<?php

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Models\FinancePayment;
use App\Domain\Finance\Models\FinanceReceiptJob;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

final class DownloadFinanceReceipt
{
    public function __construct(private readonly TenantContext $context) {}

    /** @return array{content:string,filename:string,checksum:string} */
    public function handle(User $actor, string $receiptJobId): array
    {
        Gate::forUser($actor)->authorize('finance.family_accounts.read');
        Gate::forUser($actor)->authorize('finance.receipts.generate');
        $tenantId = $this->context->tenantId();
        $institutionId = $this->context->institutionId();
        abort_unless($institutionId !== null, 422);

        return DB::transaction(function () use ($actor, $institutionId, $receiptJobId, $tenantId): array {
            $job = FinanceReceiptJob::query()
                ->where('tenant_id', $tenantId)
                ->where('institution_id', $institutionId)
                ->whereKey($receiptJobId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($job->status === 'ready', 409);
            abort_unless($job->expires_at !== null && now()->lessThan($job->expires_at), 410);

            $payment = FinancePayment::query()
                ->where('tenant_id', $tenantId)
                ->where('institution_id', $institutionId)
                ->whereKey($job->finance_payment_id)
                ->firstOrFail();
            abort_unless($payment->status === 'posted', 409);

            $path = 'finance-receipts/'.$tenantId.'/'.$job->getKey().'.pdf';
            abort_unless(
                $job->artifact_disk === 'local'
                    && $job->artifact_path === $path
                    && $job->artifact_mime === 'application/pdf'
                    && is_string($job->artifact_checksum)
                    && preg_match('/^[a-f0-9]{64}$/D', $job->artifact_checksum) === 1
                    && (int) $job->artifact_size_bytes > 0,
                409,
            );
            $disk = Storage::disk('local');
            abort_unless($disk->exists($path), 409);
            $content = $disk->get($path);
            abort_unless(
                is_string($content)
                    && str_starts_with($content, '%PDF-')
                    && strlen($content) === (int) $job->artifact_size_bytes
                    && hash_equals($job->artifact_checksum, hash('sha256', $content)),
                409,
            );

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'finance.receipt.downloaded',
                'aggregate_type' => 'finance_receipt_job',
                'aggregate_id' => $job->getKey(),
                'after' => ['status' => 'ready', 'checksum' => $job->artifact_checksum, 'size_bytes' => $job->artifact_size_bytes],
                'metadata' => ['purpose' => $job->purpose, 'expires_at' => CarbonImmutable::parse($job->expires_at)->toIso8601String()],
                'occurred_at' => now(),
            ]);
            $number = preg_replace('/[^A-Za-z0-9._-]/', '-', $payment->receipt_number);

            return [
                'content' => $content,
                'filename' => 'receipt-'.($number ?: 'payment').'.pdf',
                'checksum' => $job->artifact_checksum,
            ];
        }, attempts: 3);
    }
}
