<?php

namespace App\Domain\Academics\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Models\AcademicSection;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\SubjectOffering;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class CreateSubjectOffering
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): SubjectOffering
    {
        Gate::forUser($actor)->authorize('academics.sessions.manage');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $campusId = $context->campusId()
            ?? throw ValidationException::withMessages(['context' => 'Campus context is required.']);

        return DB::transaction(function () use ($actor, $input, $context, $institutionId, $campusId): SubjectOffering {
            $session = AcademicSession::query()
                ->where('institution_id', $institutionId)
                ->where('campus_id', $campusId)
                ->whereIn('status', ['planning', 'active'])
                ->whereKey($input['academic_session_id'])
                ->first();

            if ($session === null) {
                throw ValidationException::withMessages(['academic_session_id' => 'Select an available academic session.']);
            }

            $section = AcademicSection::query()
                ->where('campus_id', $campusId)
                ->where('status', 'active')
                ->whereKey($input['academic_section_id'])
                ->first();

            if ($section === null) {
                throw ValidationException::withMessages(['academic_section_id' => 'Select an available academic section.']);
            }

            $subject = Subject::query()
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->whereKey($input['subject_id'])
                ->first();

            if ($subject === null) {
                throw ValidationException::withMessages(['subject_id' => 'Select an available subject.']);
            }

            $scope = [
                'academic_session_id' => $session->getKey(),
                'academic_section_id' => $section->getKey(),
                'subject_id' => $subject->getKey(),
            ];
            $lockKey = implode(':', ['academic-subject-offering', $context->tenantId(), ...array_values($scope)]);
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$lockKey]);

            if (SubjectOffering::query()->where($scope)->exists()) {
                throw ValidationException::withMessages(['subject_id' => 'This subject is already assigned to the selected session and section.']);
            }

            $offering = SubjectOffering::query()->create([
                ...$scope,
                'teacher_user_id' => null,
                'credits' => $input['credits'] ?? null,
                'status' => 'active',
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'academics.subject_offering.created',
                'aggregate_type' => 'subject_offering',
                'aggregate_id' => $offering->getKey(),
                'after' => [
                    ...$scope,
                    'credits' => $input['credits'] ?? null,
                    'status' => 'active',
                ],
                'occurred_at' => now(),
            ]);

            return $offering->load(['subject', 'academicSection.academicClass']);
        }, attempts: 3);
    }
}
