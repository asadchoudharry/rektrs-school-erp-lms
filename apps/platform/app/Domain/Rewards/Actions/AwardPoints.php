<?php

namespace App\Domain\Rewards\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Rewards\Models\RewardPointEntry;
use App\Domain\Sis\Models\Enrollment;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

final class AwardPoints
{
    /** @param array<string, mixed> $input
     * @return array{entry: RewardPointEntry, replayed: bool}
     */
    public function handle(User $actor, array $input, string $idempotencyKey): array
    {
        $context = app(TenantContext::class);
        try {
            $tenant = $context->tenantId();
        } catch (LogicException) {
            throw ValidationException::withMessages(['context' => 'Tenant context is required.']);
        }

        $institution = $context->institutionId();
        $campus = $context->campusId();
        $session = $context->academicSessionId();
        foreach ([$tenant, $institution, $campus, $session] as $id) {
            if (! is_string($id) || ! Str::isUuid($id)) {
                throw ValidationException::withMessages(['context' => 'Complete school context is required.']);
            }
        }

        Gate::forUser($actor)->authorize('rewards.points.award');
        $membership = TenantMembership::query()->where('tenant_id', $tenant)->where('user_id', $actor->getKey())
            ->where('status', 'active')->first();
        abort_unless($membership !== null && in_array($membership->role_key, ['institution_admin', 'teacher'], true), 403);

        $validated = Validator::make($input, [
            'student_id' => ['required', 'uuid'],
            'points' => ['required', 'integer', 'between:1,1000000'],
            'reason' => ['required', 'string', 'max:250'],
        ])->validate();
        $studentId = strtolower((string) $validated['student_id']);
        $points = (int) $validated['points'];
        $reason = trim((string) $validated['reason']);
        if ($reason === '' || strlen($idempotencyKey) < 16 || strlen($idempotencyKey) > 180) {
            throw ValidationException::withMessages(['award' => 'Reason and valid idempotency key are required.']);
        }

        $keyHash = hash('sha256', $idempotencyKey);
        $fingerprint = hash('sha256', json_encode([
            $tenant, $institution, $campus, $session, (string) $actor->getKey(), $studentId, $points, $reason,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($tenant, $institution, $campus, $session, $actor, $membership, $studentId, $points, $reason, $keyHash, $fingerprint): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["reward-points:{$tenant}:{$keyHash}"]);
            $existing = RewardPointEntry::query()->where('request_key_hash', $keyHash)->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['idempotency_key' => 'Reward replay does not match the original request evidence or actor.']);
                }

                return ['entry' => $existing, 'replayed' => true];
            }

            $student = Student::query()->whereKey($studentId)->where('institution_id', $institution)->where('status', 'active')->lockForUpdate()->first();
            $enrollment = Enrollment::query()->where('student_id', $studentId)
                ->where('campus_id', $campus)->where('academic_session_id', $session)
                ->where('status', 'active')->lockForUpdate()->first();
            $validSession = DB::table('academic_sessions')->where('tenant_id', $tenant)
                ->where('id', $session)->where('institution_id', $institution)->where('campus_id', $campus)->exists();
            $validCampus = DB::table('campuses')->where('tenant_id', $tenant)
                ->where('id', $campus)->where('institution_id', $institution)->exists();
            if ($student === null || $enrollment === null || ! $validSession || ! $validCampus) {
                throw ValidationException::withMessages(['student_id' => 'An active learner enrollment in this school context is required.']);
            }

            if ($membership->role_key === 'teacher') {
                $assigned = DB::table('subject_offerings as offerings')
                    ->join('academic_sections as sections', function ($join): void {
                        $join->on('sections.id', '=', 'offerings.academic_section_id')
                            ->on('sections.tenant_id', '=', 'offerings.tenant_id');
                    })
                    ->join('academic_classes as classes', function ($join): void {
                        $join->on('classes.id', '=', 'sections.academic_class_id')
                            ->on('classes.tenant_id', '=', 'sections.tenant_id');
                    })
                    ->join('academic_programs as programs', function ($join): void {
                        $join->on('programs.id', '=', 'classes.academic_program_id')
                            ->on('programs.tenant_id', '=', 'classes.tenant_id');
                    })
                    ->where('offerings.tenant_id', $tenant)
                    ->where('offerings.academic_session_id', $session)
                    ->where('offerings.academic_section_id', $enrollment->academic_section_id)
                    ->where('offerings.teacher_user_id', $actor->getKey())
                    ->where('offerings.status', 'active')
                    ->where('sections.campus_id', $campus)
                    ->where('sections.status', 'active')
                    ->where('programs.institution_id', $institution)
                    ->exists();

                abort_unless($assigned, 403, 'Teachers may award points only to students in sections with an active subject assignment.');
            }

            $entry = RewardPointEntry::query()->create([
                'institution_id' => $institution,
                'campus_id' => $campus,
                'academic_session_id' => $session,
                'student_id' => $studentId,
                'enrollment_id' => $enrollment->getKey(),
                'awarded_by' => $actor->getKey(),
                'points_delta' => $points,
                'reason' => $reason,
                'request_key_hash' => $keyHash,
                'request_fingerprint' => $fingerprint,
                'created_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenant,
                'actor_id' => $actor->getKey(),
                'action' => 'rewards.points.awarded',
                'aggregate_type' => 'reward_point_entry',
                'aggregate_id' => $entry->getKey(),
                'after' => ['student_id' => $studentId, 'points_delta' => $points],
                'metadata' => ['request_key_hash' => $keyHash, 'request_fingerprint' => $fingerprint],
                'occurred_at' => now(),
            ]);

            return ['entry' => $entry, 'replayed' => false];
        }, attempts: 3);
    }
}
