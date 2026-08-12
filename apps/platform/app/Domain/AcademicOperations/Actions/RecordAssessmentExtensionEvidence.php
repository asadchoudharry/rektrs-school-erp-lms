<?php

namespace App\Domain\AcademicOperations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\AcademicOperations\Models\AssessmentExtension;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordAssessmentExtensionEvidence
{
    /** @param array<string, mixed> $input */
    public function handle(
        User $actor,
        AssessmentExtension $extension,
        array $input,
    ): string {
        Gate::forUser($actor)->authorize('exams.assessment_extensions.record');

        return DB::transaction(function () use ($actor, $extension, $input): string {
            $extension = AssessmentExtension::query()
                ->lockForUpdate()
                ->findOrFail($extension->getKey());

            $recordId = (string) Str::uuid7();
            if ($extension->extension_type === 'cbse') {
                DB::table('cbse_observations')->upsert([[
                    'id' => $recordId,
                    'tenant_id' => app(TenantContext::class)->tenantId(),
                    'assessment_extension_id' => $extension->getKey(),
                    'enrollment_id' => $input['enrollment_id'],
                    'competency_code' => $input['competency_code'],
                    'achievement_level' => $input['achievement_level'],
                    'evidence' => json_encode($input['evidence'] ?? [], JSON_THROW_ON_ERROR),
                    'recorded_by' => $actor->getKey(),
                    'recorded_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]], [
                    'tenant_id',
                    'assessment_extension_id',
                    'enrollment_id',
                    'competency_code',
                ], [
                    'achievement_level',
                    'evidence',
                    'recorded_by',
                    'recorded_at',
                    'updated_at',
                ]);
            } elseif ($extension->extension_type === 'online') {
                DB::table('online_assessment_attempts')->upsert([[
                    'id' => $recordId,
                    'tenant_id' => app(TenantContext::class)->tenantId(),
                    'assessment_extension_id' => $extension->getKey(),
                    'enrollment_id' => $input['enrollment_id'],
                    'attempt_number' => $input['attempt_number'],
                    'status' => $input['status'],
                    'started_at' => $input['started_at'],
                    'submitted_at' => $input['submitted_at'] ?? null,
                    'score_scaled' => $input['score_scaled'] ?? null,
                    'proctor_evidence_hash' => $input['proctor_evidence_hash'] ?? null,
                    'submission_hash' => $input['submission_hash'] ?? null,
                    'timing_evidence' => json_encode($input['timing_evidence'] ?? [], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]], [
                    'tenant_id',
                    'assessment_extension_id',
                    'enrollment_id',
                    'attempt_number',
                ], [
                    'status',
                    'submitted_at',
                    'score_scaled',
                    'proctor_evidence_hash',
                    'submission_hash',
                    'timing_evidence',
                    'updated_at',
                ]);
            } else {
                throw ValidationException::withMessages([
                    'extension' => 'Only CBSE and online assessment evidence is supported by this adapter.',
                ]);
            }

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => "assessment_extension.{$extension->extension_type}.recorded",
                'aggregate_type' => 'assessment_extension',
                'aggregate_id' => $extension->getKey(),
                'after' => [
                    'enrollment_id' => $input['enrollment_id'],
                    'record_id' => $recordId,
                ],
                'metadata' => ['extension_version' => $extension->version],
                'occurred_at' => now(),
            ]);

            return $recordId;
        }, attempts: 3);
    }
}
