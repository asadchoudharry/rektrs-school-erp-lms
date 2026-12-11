<?php

namespace App\Jobs\Finance;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Finance\Contracts\FinanceExportRenderer;
use App\Domain\Finance\Models\FinanceExportJob;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RenderFinanceExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $exportJobId,
    ) {
        $this->onQueue('finance-exports');
    }

    public function handle(
        TenantContext $context,
        FinanceExportRenderer $renderer,
        PostgresTenantScope $databaseScope,
    ): void {
        $context->initialize($this->tenantId, $this->institutionId, $this->campusId);
        $databaseScope->activate($this->tenantId);

        try {
            DB::transaction(function () use ($renderer): void {
                $job = FinanceExportJob::query()->lockForUpdate()->findOrFail($this->exportJobId);
                if ($job->expires_at?->isPast()) {
                    $job->update(['status' => 'expired', 'failure_code' => 'artifact_window_expired', 'failed_at' => now()]);

                    return;
                }
                if (! in_array($job->status, ['queued', 'retrying'], true)) {
                    return;
                }

                $job->update(['status' => 'rendering']);
                $artifact = $renderer->render($job);
                $job->update([
                    'status' => 'ready',
                    'artifact_disk' => $artifact['disk'],
                    'artifact_path' => $artifact['path'],
                    'artifact_checksum' => $artifact['checksum'],
                    'artifact_mime' => $artifact['mime'],
                    'artifact_size_bytes' => $artifact['size_bytes'],
                    'completed_at' => now(),
                ]);

                AuditEvent::query()->create([
                    'tenant_id' => $this->tenantId,
                    'actor_id' => $job->requested_by,
                    'action' => 'finance.export.rendered',
                    'aggregate_type' => 'finance_export_job',
                    'aggregate_id' => $job->getKey(),
                    'after' => [
                        'status' => 'ready',
                        'checksum' => $artifact['checksum'],
                        'size_bytes' => $artifact['size_bytes'],
                    ],
                    'metadata' => ['purpose' => $job->purpose, 'expires_at' => $job->expires_at?->toIso8601String()],
                    'occurred_at' => now(),
                ]);
            }, attempts: 3);
        } catch (Throwable $error) {
            FinanceExportJob::query()->whereKey($this->exportJobId)->update([
                'status' => $this->attempts() < $this->tries ? 'retrying' : 'failed',
                'failure_code' => 'renderer_failed',
                'failed_at' => now(),
            ]);
            throw $error;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }
}
