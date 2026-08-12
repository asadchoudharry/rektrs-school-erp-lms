<?php

namespace App\Jobs\Learning;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Contracts\LmsPackageInspector;
use App\Domain\Learning\Models\LearningArtifact;
use App\Domain\Learning\Models\LmsInteroperabilityPackage;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

final class InspectLmsInteroperabilityPackage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly string $tenantId,
        public readonly string $institutionId,
        public readonly ?string $campusId,
        public readonly string $packageId,
    ) {
        $this->onQueue('learning-package-inspection');
    }

    public function handle(
        TenantContext $context,
        PostgresTenantScope $databaseScope,
        LmsPackageInspector $inspector,
    ): void
    {
        $context->initialize($this->tenantId, $this->institutionId, $this->campusId);
        $databaseScope->activate($this->tenantId);

        try {
            DB::transaction(function () use ($inspector): void {
                $package = LmsInteroperabilityPackage::query()->lockForUpdate()->findOrFail($this->packageId);
                if ($package->status !== 'validating') {
                    return;
                }
                $artifact = LearningArtifact::query()->findOrFail($package->learning_artifact_id);
                $evidence = $inspector->inspect($artifact);
                $valid = hash_equals($package->manifest_checksum, $evidence['manifest_checksum'])
                    && $evidence['archive_entry_count'] <= 10000
                    && $evidence['expanded_size_bytes'] <= 2_147_483_648
                    && $evidence['path_traversal_detected'] === false
                    && $evidence['malware_scan_status'] === 'clean';
                if ($evidence['active_content_detected'] !== false) {
                    $valid = false;
                }
                $package->update([
                    'validation_evidence' => [
                        'archive_entry_count' => $evidence['archive_entry_count'],
                        'expanded_size_bytes' => $evidence['expanded_size_bytes'],
                        'path_traversal_rejected' => $evidence['path_traversal_detected'] === false,
                        'active_content_quarantined' => $evidence['active_content_detected'],
                        'malware_scan_status' => $evidence['malware_scan_status'],
                    ],
                    'status' => $valid ? 'review_ready' : 'rejected',
                ]);
                if (! $valid) {
                    $artifact->update(['status' => 'rejected']);
                }
                AuditEvent::query()->create([
                    'tenant_id' => $this->tenantId,
                    'actor_id' => $package->requested_by,
                    'action' => 'lms.interoperability.inspected',
                    'aggregate_type' => 'lms_interoperability_package',
                    'aggregate_id' => $package->getKey(),
                    'after' => ['status' => $package->status],
                    'metadata' => [
                        'manifest_checksum' => $evidence['manifest_checksum'],
                        'archive_entry_count' => $evidence['archive_entry_count'],
                        'malware_scan_status' => $evidence['malware_scan_status'],
                    ],
                    'occurred_at' => now(),
                ]);
            }, attempts: 3);
        } catch (Throwable $error) {
            LmsInteroperabilityPackage::query()
                ->whereKey($this->packageId)
                ->where('status', 'validating')
                ->update(['status' => $this->attempts() < $this->tries ? 'validating' : 'failed']);
            throw $error;
        } finally {
            $databaseScope->clear();
            $context->clear();
        }
    }
}
