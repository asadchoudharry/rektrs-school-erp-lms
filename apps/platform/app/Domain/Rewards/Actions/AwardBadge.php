<?php

namespace App\Domain\Rewards\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Rewards\Models\RewardBadgeAward;
use App\Domain\Rewards\Models\RewardBadgeDefinition;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AwardBadge
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): RewardBadgeAward
    {
        $context = app(TenantContext::class);
        $tenant = $context->tenantId();
        $institution = $context->institutionId();
        $campus = $context->campusId();
        $session = $context->academicSessionId();
        foreach ([$tenant, $institution, $campus, $session] as $id) {
            if (! is_string($id) || ! Str::isUuid($id)) {
                throw ValidationException::withMessages(['context' => 'Complete school context is required.']);
            }
        }
        Gate::forUser($actor)->authorize('rewards.badges.award');
        $membership = TenantMembership::query()->where('tenant_id', $tenant)->where('user_id', $actor->getKey())->where('status', 'active')->first();
        abort_unless($membership !== null && in_array($membership->role_key, ['institution_admin', 'teacher'], true), 403);
        $validated = Validator::make($input, [
            'student_id' => ['required', 'uuid'],
            'badge_definition_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:250'],
        ])->validate();
        $reason = trim((string) $validated['reason']);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Award reason is required.']);
        }

        return DB::transaction(function () use ($actor, $membership, $tenant, $institution, $campus, $session, $validated, $reason): RewardBadgeAward {
            $student = Student::query()->whereKey($validated['student_id'])->where('institution_id', $institution)
                ->where('status', 'active')->lockForUpdate()->first();
            $enrollment = Enrollment::query()->where('student_id', $validated['student_id'])->where('campus_id', $campus)
                ->where('academic_session_id', $session)->where('status', 'active')->lockForUpdate()->first();
            $badge = RewardBadgeDefinition::query()->whereKey($validated['badge_definition_id'])
                ->where('institution_id', $institution)->first();
            if ($student === null || $enrollment === null || $badge === null) {
                throw ValidationException::withMessages(['student_id' => 'Active student, enrollment and badge must belong to this school context.']);
            }
            if ($membership->role_key === 'teacher') {
                $assigned = DB::table('subject_offerings as offerings')
                    ->join('academic_sections as sections', function ($join): void {
                        $join->on('sections.id', '=', 'offerings.academic_section_id')->on('sections.tenant_id', '=', 'offerings.tenant_id');
                    })
                    ->join('academic_classes as classes', function ($join): void {
                        $join->on('classes.id', '=', 'sections.academic_class_id')->on('classes.tenant_id', '=', 'sections.tenant_id');
                    })
                    ->join('academic_programs as programs', function ($join): void {
                        $join->on('programs.id', '=', 'classes.academic_program_id')->on('programs.tenant_id', '=', 'sections.tenant_id');
                    })
                    ->where('offerings.tenant_id', $tenant)->where('offerings.academic_session_id', $session)
                    ->where('offerings.academic_section_id', $enrollment->academic_section_id)
                    ->where('offerings.teacher_user_id', $actor->getKey())->where('offerings.status', 'active')
                    ->where('sections.campus_id', $campus)->where('sections.status', 'active')
                    ->where('programs.institution_id', $institution)->exists();
                abort_unless($assigned, 403);
            }
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [
                'reward-badge-award:'.$tenant.':'.$session.':'.$student->getKey().':'.$badge->getKey(),
            ]);
            if (RewardBadgeAward::query()->where('academic_session_id', $session)->where('student_id', $student->getKey())
                ->where('badge_definition_id', $badge->getKey())->exists()) {
                throw ValidationException::withMessages(['badge_definition_id' => 'This badge has already been awarded to this student in this academic session.']);
            }
            $award = RewardBadgeAward::query()->create([
                'institution_id' => $institution, 'campus_id' => $campus, 'academic_session_id' => $session,
                'student_id' => $student->getKey(), 'enrollment_id' => $enrollment->getKey(),
                'badge_definition_id' => $badge->getKey(), 'awarded_by' => $actor->getKey(),
                'reason' => $reason, 'awarded_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenant, 'actor_id' => $actor->getKey(), 'action' => 'rewards.badge.awarded',
                'aggregate_type' => 'reward_badge_award', 'aggregate_id' => $award->getKey(),
                'after' => ['student_id' => $student->getKey(), 'badge_definition_id' => $badge->getKey(), 'reason' => $reason],
                'occurred_at' => now(),
            ]);

            return $award;
        }, attempts: 3);
    }
}
