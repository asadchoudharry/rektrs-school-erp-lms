<?php

namespace App\Jobs\Learning;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Contracts\LearningCertificateRenderer;
use App\Domain\Learning\Models\LearningArtifact;
use App\Domain\Learning\Models\LearningCertificateIssuance;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class RenderLearningCertificate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $issuanceId,
    ) {
        $this->onQueue('learning-certificates');
    }

    public function handle(
        TenantContext $context,
        LearningCertificateRenderer $renderer,
        PostgresTenantScope $databaseScope,
    ): void {
        $context->initialize($this->tenantId, $this->institutionId, $this->campusId);
        $databaseScope->activate($this->tenantId);

        try {
            DB::transaction(function () use ($renderer): void {
                $issuance = LearningCertificateIssuance::query()
                    ->lockForUpdate()
                    ->findOrFail($this->issuanceId);
                if ($issuance->status !== 'queued') {
                    return;
                }
                $issuance->update(['status' => 'rendering']);
                $artifact = $renderer->render($issuance);
                $tenantPrefix = sprintf('tenants/%s/learning/certificates/', $this->tenantId);
                if (! str_starts_with($artifact['path'], $tenantPrefix)) {
                    throw new RuntimeException('Certificate renderer returned a cross-tenant storage path.');
                }
                if (
                    ! preg_match('/^[a-f0-9]{64}$/', (string) ($artifact['checksum'] ?? ''))
                    || ($artifact['mime'] ?? null) !== 'application/pdf'
                    || (int) ($artifact['size_bytes'] ?? 0) < 1
                ) {
                    throw new RuntimeException('Certificate renderer returned invalid artifact evidence.');
                }
                $record = LearningArtifact::query()->create([
                    'institution_id' => $this->institutionId,
                    'campus_id' => $this->campusId,
                    'artifact_key' => 'certificate:'.$issuance->issuance_key,
                    'purpose' => 'learning_certificate',
                    'storage_disk' => $artifact['disk'],
                    'storage_path' => $artifact['path'],
                    'content_checksum' => $artifact['checksum'],
                    'mime_type' => $artifact['mime'],
                    'size_bytes' => $artifact['size_bytes'],
                    'retention_class' => 'credential_record',
                    'status' => 'ready',
                    'created_by' => $issuance->approved_by,
                ]);
                $issuance->update([
                    'learning_artifact_id' => $record->getKey(),
                    'status' => 'issued',
                    'issued_at' => now(),
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => $this->tenantId,
                    'actor_id' => $issuance->approved_by,
                    'action' => 'lms.certificate.issued',
                    'aggregate_type' => 'learning_certificate_issuance',
                    'aggregate_id' => $issuance->getKey(),
                    'after' => [
                        'status' => 'issued',
                        'artifact_checksum' => $record->content_checksum,
                    ],
                    'metadata' => [
                        'verification_hash' => $issuance->verification_hash,
                        'storage_policy' => 'tenant_isolated_credential_record',
                    ],
                    'occurred_at' => now(),
                ]);
            }, attempts: 3);
        } catch (Throwable $error) {
            LearningCertificateIssuance::query()->whereKey($this->issuanceId)->update([
                'status' => $this->attempts() < $this->tries ? 'queued' : 'failed',
            ]);
            throw $error;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }
}
