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
     *  @return array{issuance: LearningCertificateIssuance, replayed: bool}
     */
    public function handle(
        User $actor,
        LearningCertificateTemplate $template,
        LmsCourse $course,
        array $input,
    ): array {
        Gate::forUser($actor)->authorize('lms.certificates.issue');
        $context = app(TenantContext::class);
        $existing = LearningCertificateIssuance::query()
            ->where('issuance_key', $input['issuance_key'])
            ->first();
        if ($existing !== null) {
            if (
                (string) $existing->student_id !== (string) $input['student_id']
                || ! hash_equals((string) $existing->evidence_checksum, (string) $input['evidence_checksum'])
            ) {
                throw ValidationException::withMessages([
                    'issuance_key' => 'Certificate identity was replayed with different learner or evidence.',
                ]);
            }

            return ['issuance' => $existing, 'replayed' => true];
        }
        if ($template->status !== 'published' || $course->status !== 'published') {
            throw ValidationException::withMessages([
                'certificate' => 'Certificates require a published template and course.',
            ]);
        }
        if ((string) $template->created_by === (string) $actor->getKey()) {
            throw ValidationException::withMessages([
                'actor' => 'Maker-checker control requires a different certificate issuer.',
            ]);
        }
        if (
            (string) $template->institution_id !== (string) $course->institution_id
            || (string) $template->institution_id !== (string) $context->institutionId()
        ) {
            throw ValidationException::withMessages([
                'certificate' => 'Certificate template, course and active institution must match.',
            ]);
        }
        $publishedEvidence = DB::table('lms_gradebook_entries')
            ->where('student_id', $input['student_id'])
            ->where('lms_course_id', $course->getKey())
            ->where('status', 'published')
            ->exists();
        if (! $publishedEvidence) {
            throw ValidationException::withMessages([
                'gradebook' => 'Published gradebook evidence is required before certificate issuance.',
            ]);
        }

        return DB::transaction(function () use ($actor, $context, $course, $input, $template): array {
            $issuance = LearningCertificateIssuance::query()->create([
                'institution_id' => $context->institutionId(),
                'learning_certificate_template_id' => $template->getKey(),
                'lms_course_id' => $course->getKey(),
                'student_id' => $input['student_id'],
                'issuance_key' => $input['issuance_key'],
                'verification_hash' => $input['verification_hash'],
                'evidence_checksum' => $input['evidence_checksum'],
                'status' => 'queued',
                'requested_by' => $template->created_by,
                'approved_by' => $actor->getKey(),
            ]);
            RenderLearningCertificate::dispatch(
                $context->tenantId(),
                $context->institutionId(),
                $context->campusId(),
                $issuance->getKey(),
            )->afterCommit();
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.certificate.queued',
                'aggregate_type' => 'learning_certificate_issuance',
                'aggregate_id' => $issuance->getKey(),
                'after' => ['status' => 'queued'],
                'metadata' => [
                    'verification_hash' => $issuance->verification_hash,
                    'evidence_checksum' => $issuance->evidence_checksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['issuance' => $issuance, 'replayed' => false];
        }, attempts: 3);
    }
}
