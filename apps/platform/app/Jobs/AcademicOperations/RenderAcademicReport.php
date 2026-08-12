<?php

namespace App\Jobs\AcademicOperations;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Contracts\AcademicReportRenderer;
use App\Domain\AcademicOperations\Models\AcademicReportJob;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RenderAcademicReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $reportJobId,
    ) {
        $this->onQueue('academic-reports');
    }

    public function handle(
        TenantContext $context,
        AcademicReportRenderer $renderer,
        PostgresTenantScope $databaseScope,
    ): void {
        $context->initialize(
            tenantId: $this->tenantId,
            institutionId: $this->institutionId,
            campusId: $this->campusId,
        );
        $databaseScope->activate($this->tenantId);

        try {
            DB::transaction(function () use ($renderer): void {
                $report = AcademicReportJob::query()
                    ->lockForUpdate()
                    ->findOrFail($this->reportJobId);

                if ($report->expires_at?->isPast()) {
                    $report->update([
                        'status' => 'expired',
                        'failure_code' => 'artifact_window_expired',
                        'failed_at' => now(),
                    ]);

                    return;
                }
                if (! in_array($report->status, ['queued', 'retrying'], true)) {
                    return;
                }

                $report->update(['status' => 'rendering']);
                $artifact = $renderer->render($report);

                $report->update([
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
                    'actor_id' => $report->requested_by,
                    'action' => 'academic_report.rendered',
                    'aggregate_type' => 'academic_report_job',
                    'aggregate_id' => $report->getKey(),
                    'after' => [
                        'status' => 'ready',
                        'checksum' => $artifact['checksum'],
                        'size_bytes' => $artifact['size_bytes'],
                        'expires_at' => $report->expires_at?->toIso8601String(),
                    ],
                    'metadata' => [
                        'purpose' => $report->purpose,
                        'retention_policy' => $report->retention_policy,
                    ],
                    'occurred_at' => now(),
                ]);
            }, attempts: 3);
        } catch (Throwable $error) {
            AcademicReportJob::query()->whereKey($this->reportJobId)->update([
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
