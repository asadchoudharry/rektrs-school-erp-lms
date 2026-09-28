<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LearningCertificateIssuance;
use App\Domain\Learning\Models\LearningCertificateTemplate;
use App\Domain\Learning\Models\LmsCourse;
use App\Jobs\Learning\RenderLearningCertificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class IssueLearningCertificate
{
    /** @param array<string, mixed> $input
     * @return array{issuance: LearningCertificateIssuance, replayed: bool}
     */
    public function handle(
        User $actor,
        LearningCertificateTemplate $template,
        LmsCourse $course,
        array $input,
    ): array {
        Gate::forUser($actor)->authorize('lms.certificates.issue');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $tenantId = $context->tenantId();
        $issuanceKey = trim((string) $input['issuance_key']);

        if (mb_strlen($issuanceKey) < 16 || mb_strlen($issuanceKey) > 180) {
            throw ValidationException::withMessages([
                'issuance_key' => 'A bounded certificate issuance identity is required.',
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $context,
            $course,
            $input,
            $institutionId,
            $issuanceKey,
            $template,
            $tenantId,
        ): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["learning-certificate:{$tenantId}:{$issuanceKey}"],
            );

            $lockedTemplate = LearningCertificateTemplate::query()
                ->whereKey($template->getKey())
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->first();
            $lockedCourse = LmsCourse::query()
                ->whereKey($course->getKey())
                ->where('institution_id', $institutionId)
                ->lockForUpdate()
                ->first();

            if ($lockedTemplate === null || $lockedCourse === null) {
                throw ValidationException::withMessages([
                    'certificate' => 'Certificate template and course must belong to the active institution.',
                ]);
            }

            $existing = LearningCertificateIssuance::query()
                ->where('issuance_key', $issuanceKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (
                    (string) $existing->learning_certificate_template_id !== (string) $lockedTemplate->getKey()
                    || (string) $existing->lms_course_id !== (string) $lockedCourse->getKey()
                    || (string) $existing->student_id !== (string) $input['student_id']
                    || ! hash_equals((string) $existing->evidence_checksum, (string) $input['evidence_checksum'])
                    || ! hash_equals((string) $existing->verification_hash, (string) $input['verification_hash'])
                    || (string) $existing->approved_by !== (string) $actor->getKey()
                ) {
                    throw ValidationException::withMessages([
                        'issuance_key' => 'Certificate identity was replayed with different template, course, learner, evidence, verification or approver.',
                    ]);
                }

                return ['issuance' => $existing->refresh(), 'replayed' => true];
            }

            if ($lockedTemplate->status !== 'published' || $lockedCourse->status !== 'published') {
                throw ValidationException::withMessages([
                    'certificate' => 'Certificates require a published template and course.',
                ]);
            }
            if ((string) $lockedTemplate->created_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different certificate issuer.',
                ]);
            }

            $publishedEvidence = DB::table('lms_gradebook_entries')
                ->where('tenant_id', $tenantId)
                ->where('student_id', $input['student_id'])
                ->where('lms_course_id', $lockedCourse->getKey())
                ->where('status', 'published')
                ->lockForUpdate()
                ->exists();
            if (! $publishedEvidence) {
                throw ValidationException::withMessages([
                    'gradebook' => 'Published gradebook evidence is required before certificate issuance.',
                ]);
            }

            $issuance = LearningCertificateIssuance::query()->create([
                'institution_id' => $institutionId,
                'learning_certificate_template_id' => $lockedTemplate->getKey(),
                'lms_course_id' => $lockedCourse->getKey(),
                'student_id' => $input['student_id'],
                'issuance_key' => $issuanceKey,
                'verification_hash' => $input['verification_hash'],
                'evidence_checksum' => $input['evidence_checksum'],
                'status' => 'queued',
                'requested_by' => $lockedTemplate->created_by,
                'approved_by' => $actor->getKey(),
            ]);

            RenderLearningCertificate::dispatch(
                $tenantId,
                $institutionId,
                $context->campusId(),
                $issuance->getKey(),
            )->afterCommit();

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'lms.certificate.queued',
                'aggregate_type' => 'learning_certificate_issuance',
                'aggregate_id' => $issuance->getKey(),
                'after' => ['status' => 'queued'],
                'metadata' => [
                    'verification_hash' => $issuance->verification_hash,
                    'evidence_checksum' => $issuance->evidence_checksum,
                    'template_id' => $lockedTemplate->getKey(),
                    'course_id' => $lockedCourse->getKey(),
                ],
                'occurred_at' => now(),
            ]);

            return ['issuance' => $issuance, 'replayed' => false];
        }, attempts: 3);
    }
}
