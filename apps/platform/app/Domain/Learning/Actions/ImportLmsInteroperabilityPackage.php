<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LearningArtifact;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsInteroperabilityPackage;
use App\Domain\Learning\Support\LmsInteroperabilityCatalog;
use App\Jobs\Learning\InspectLmsInteroperabilityPackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ImportLmsInteroperabilityPackage
{
    /** @param array<string, mixed> $input
     *  @return array{package: LmsInteroperabilityPackage, replayed: bool}
     */
    public function handle(User $actor, LmsCourse $course, array $input): array
    {
        Gate::forUser($actor)->authorize('lms.interoperability.import');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $profile = LmsInteroperabilityCatalog::require((string) $input['profile']);
        $packageKey = (string) $input['package_key'];

        if ($profile['standard'] !== 'scorm') {
            throw ValidationException::withMessages([
                'profile' => 'Archive import is restricted to supported SCORM profiles.',
            ]);
        }
        if ($course->status !== 'published') {
            throw ValidationException::withMessages([
                'course' => 'Only a published course accepts an interoperability package.',
            ]);
        }
        if (! in_array($input['mime_type'], ['application/zip', 'application/x-zip-compressed'], true)) {
            throw ValidationException::withMessages(['mime_type' => 'SCORM packages must be ZIP archives.']);
        }
        if ((int) $input['size_bytes'] < 1 || (int) $input['size_bytes'] > 536_870_912) {
            throw ValidationException::withMessages([
                'size_bytes' => 'Interoperability packages must be between 1 byte and 512 MiB.',
            ]);
        }
        $tenantPrefix = sprintf('tenants/%s/learning/', $context->tenantId());
        $storagePath = (string) $input['storage_path'];
        if (
            ! str_starts_with($storagePath, $tenantPrefix)
            || str_contains($storagePath, '..')
            || str_contains($storagePath, '\\')
            || str_contains($storagePath, "\0")
        ) {
            throw ValidationException::withMessages([
                'storage_path' => 'Learning artifacts require a tenant-isolated storage prefix.',
            ]);
        }

        return DB::transaction(function () use ($actor, $context, $course, $input, $institutionId, $packageKey, $profile): array {
            $existing = LmsInteroperabilityPackage::query()
                ->where('package_key', $packageKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (
                    (string) $existing->lms_course_id !== (string) $course->getKey()
                    || ! hash_equals((string) $existing->manifest_checksum, (string) $input['manifest_checksum'])
                ) {
                    throw ValidationException::withMessages([
                        'package_key' => 'Package identity was replayed with different course or manifest evidence.',
                    ]);
                }

                return ['package' => $existing, 'replayed' => true];
            }

            $artifact = LearningArtifact::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'artifact_key' => $packageKey,
                'purpose' => 'lms_interoperability_package',
                'storage_disk' => $input['storage_disk'],
                'storage_path' => $input['storage_path'],
                'content_checksum' => $input['content_checksum'],
                'mime_type' => $input['mime_type'],
                'size_bytes' => $input['size_bytes'],
                'retention_class' => 'course_package',
                'status' => 'quarantined',
                'created_by' => $actor->getKey(),
            ]);
            $package = LmsInteroperabilityPackage::query()->create([
                'institution_id' => $context->institutionId(),
                'lms_course_id' => $course->getKey(),
                'learning_artifact_id' => $artifact->getKey(),
                'package_key' => $packageKey,
                'standard' => $profile['standard'],
                'standard_version' => $profile['version'],
                'manifest_checksum' => $input['manifest_checksum'],
                'launch_metadata' => $input['launch_metadata'] ?? [],
                'validation_evidence' => ['inspection_queued' => true],
                'status' => 'validating',
                'requested_by' => $actor->getKey(),
            ]);
            InspectLmsInteroperabilityPackage::dispatch(
                $context->tenantId(),
                $institutionId,
                $context->campusId(),
                $package->getKey(),
            )->afterCommit();

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.interoperability.imported',
                'aggregate_type' => 'lms_interoperability_package',
                'aggregate_id' => $package->getKey(),
                'after' => [
                    'standard' => $package->standard,
                    'version' => $package->standard_version,
                    'status' => $package->status,
                ],
                'metadata' => [
                    'content_checksum' => $artifact->content_checksum,
                    'manifest_checksum' => $package->manifest_checksum,
                    'storage_policy' => 'tenant_prefix_and_quarantine',
                ],
                'occurred_at' => now(),
            ]);

            return ['package' => $package, 'replayed' => false];
        }, attempts: 3);
    }
}
