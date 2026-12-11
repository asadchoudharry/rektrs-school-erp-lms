<?php

namespace App\Jobs\Operations;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Contracts\PayrollBankExportRenderer;
use App\Domain\Operations\Models\PayrollBankExportJob;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RenderPayrollBankExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $exportJobId,
    ) {
        $this->onQueue('payroll-bank-exports');
    }

    public function handle(
        TenantContext $context,
        PayrollBankExportRenderer $renderer,
        PostgresTenantScope $databaseScope,
    ): void {
        $context->initialize($this->tenantId, $this->institutionId, $this->campusId);
        $databaseScope->activate($this->tenantId);

        try {
            DB::transaction(function () use ($renderer): void {
                $job = PayrollBankExportJob::query()->lockForUpdate()->findOrFail($this->exportJobId);
                if ($job->expires_at?->isPast()) {
                    $job->update(['status' => 'expired', 'failure_code' => 'artifact_window_expired']);

                    return;
                }
                if (! in_array($job->status, ['queued', 'retrying'], true)) {
                    return;
                }

                $job->update(['status' => 'rendering']);
                $artifact = $renderer->render($job);
                if (! preg_match('/^[a-f0-9]{64}$/', $artifact['checksum']) || $artifact['size_bytes'] < 1) {
                    throw new \RuntimeException('Payroll renderer returned invalid artifact evidence.');
                }
                $job->update([
                    'status' => 'ready',
                    'artifact_disk' => $artifact['disk'],
                    'artifact_path' => $artifact['path'],
                    'artifact_checksum' => $artifact['checksum'],
                    'artifact_size_bytes' => $artifact['size_bytes'],
                    'completed_at' => now(),
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => $this->tenantId,
                    'actor_id' => $job->requested_by,
                    'action' => 'operations.payroll.bank_export_rendered',
                    'aggregate_type' => 'payroll_bank_export_job',
                    'aggregate_id' => $job->getKey(),
                    'after' => ['status' => 'ready', 'checksum' => $artifact['checksum']],
                    'metadata' => ['purpose' => $job->purpose, 'expires_at' => $job->expires_at?->toIso8601String()],
                    'occurred_at' => now(),
                ]);
            }, attempts: 3);
        } catch (Throwable $error) {
            PayrollBankExportJob::query()->whereKey($this->exportJobId)->update([
                'status' => $this->attempts() < $this->tries ? 'retrying' : 'failed',
                'failure_code' => 'renderer_failed',
            ]);
            throw $error;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }
}
