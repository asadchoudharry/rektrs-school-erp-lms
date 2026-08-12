<?php

namespace App\Domain\Academics;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedCurriculumQualityOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('curriculum.read');
        $query = DB::table('curriculum_maps')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderByDesc('created_at');
        foreach (['subject_code', 'status'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function stagePolicy(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['policy_key']);
            $existing = DB::table('curriculum_policy_versions')->where('tenant_id', $tenantId)
                ->where('policy_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->framework_rules_checksum, $input['framework_rules_checksum'])) {
                    throw ValidationException::withMessages(['policy_key' => 'Curriculum policy replay conflicts with governed evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $latest = (int) DB::table('curriculum_policy_versions')->where('tenant_id', $tenantId)->max('version');
            if ($input['version'] !== $latest + 1) {
                throw ValidationException::withMessages(['version' => 'Curriculum policy versions must advance monotonically without gaps.']);
            }

            return $this->insert($actor, 'curriculum_policy_versions', [
                'policy_key_hash' => $keyHash,
                'version' => $input['version'],
                'framework_rules_checksum' => $input['framework_rules_checksum'],
                'lesson_rules_checksum' => $input['lesson_rules_checksum'],
                'observation_rules_checksum' => $input['observation_rules_checksum'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'pending_approval',
                'effective_at' => $input['effective_at'] ?? null,
            ], 'curriculum.policy.staged', 'curriculum_policy', $input['framework_rules_checksum']);
        }, attempts: 3);
    }

    public function approvePolicy(User $actor, string $policyId, array $input): object
    {
        Gate::forUser($actor)->authorize('curriculum.approve');

        return DB::transaction(function () use ($actor, $policyId, $input): object {
            $policy = DB::table('curriculum_policy_versions')->where('id', $policyId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($policy->status !== 'pending_approval' || hash_equals($policy->requested_by_hash, $actorHash)
                || ! hash_equals($policy->framework_rules_checksum, $input['framework_rules_checksum'])
                || ! hash_equals($policy->lesson_rules_checksum, $input['lesson_rules_checksum'])
                || ! hash_equals($policy->observation_rules_checksum, $input['observation_rules_checksum'])) {
                throw ValidationException::withMessages(['policy' => 'Curriculum policy approval requires exact evidence and a different authorized actor.']);
            }
            DB::table('curriculum_policy_versions')->where('tenant_id', $this->tenantContext->tenantId())
                ->where('status', 'published')->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('curriculum_policy_versions')->where('id', $policyId)->update([
                'approved_by_hash' => $actorHash, 'status' => 'published', 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'curriculum.policy.published', 'curriculum_policy', $policyId, $input['approval_evidence_checksum']);

            return DB::table('curriculum_policy_versions')->where('id', $policyId)->first();
        }, attempts: 3);
    }

    public function createFramework(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.manage');

        return $this->idempotentInsert($actor, 'curriculum_frameworks', 'framework_key_hash', $input['framework_key'], [
            'authority_code' => $input['authority_code'],
            'program_code' => $input['program_code'],
            'version' => $input['version'],
            'content_checksum' => $input['content_checksum'],
            'status' => 'draft',
            'created_by_hash' => $this->actorHash($actor),
        ], 'curriculum.framework.created', 'curriculum_framework', $input['content_checksum']);
    }

    public function createOutcome(User $actor, string $frameworkId, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.manage');
        DB::table('curriculum_frameworks')->where('id', $frameworkId)->firstOrFail();

        return $this->idempotentInsert($actor, 'curriculum_outcomes', 'outcome_key_hash', $input['outcome_key'], [
            'framework_id' => $frameworkId,
            'outcome_code' => $input['outcome_code'],
            'subject_code' => $input['subject_code'],
            'stage_code' => $input['stage_code'],
            'descriptor_checksum' => $input['descriptor_checksum'],
            'assessment_rule_checksum' => $input['assessment_rule_checksum'],
        ], 'curriculum.outcome.created', 'curriculum_outcome', $input['descriptor_checksum']);
    }

    public function createMap(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.map');
        DB::table('curriculum_frameworks')->where('id', $input['framework_id'])->firstOrFail();

        return $this->idempotentInsert($actor, 'curriculum_maps', 'map_key_hash', $input['map_key'], [
            'framework_id' => $input['framework_id'],
            'academic_session_id' => $input['academic_session_id'],
            'class_reference_hash' => $this->hash($input['class_reference']),
            'subject_code' => $input['subject_code'],
            'version' => $input['version'],
            'map_checksum' => $input['map_checksum'],
            'requested_by_hash' => $this->actorHash($actor),
            'status' => 'pending_approval',
        ], 'curriculum.map.staged', 'curriculum_map', $input['map_checksum']);
    }

    public function approveMap(User $actor, string $mapId, array $input): object
    {
        Gate::forUser($actor)->authorize('curriculum.approve');

        return DB::transaction(function () use ($actor, $mapId, $input): object {
            $map = DB::table('curriculum_maps')->where('id', $mapId)->lockForUpdate()->firstOrFail();
            if ($map->status !== 'pending_approval' || hash_equals($map->requested_by_hash, $this->actorHash($actor))
                || ! hash_equals($map->map_checksum, $input['map_checksum'])) {
                throw ValidationException::withMessages(['map' => 'Curriculum map approval requires exact outcome coverage and a different authorized actor.']);
            }
            DB::table('curriculum_maps')->where('id', $mapId)->update([
                'approved_by_hash' => $this->actorHash($actor), 'status' => 'published', 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'curriculum.map.published', 'curriculum_map', $mapId, $input['approval_evidence_checksum']);

            return DB::table('curriculum_maps')->where('id', $mapId)->first();
        }, attempts: 3);
    }

    public function createUnit(User $actor, string $mapId, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.map');
        $map = DB::table('curriculum_maps')->where('id', $mapId)->firstOrFail();
        if ($map->status !== 'published') {
            throw ValidationException::withMessages(['map' => 'Curriculum units require a published outcome map.']);
        }

        return $this->idempotentInsert($actor, 'curriculum_units', 'unit_key_hash', $input['unit_key'], [
            'curriculum_map_id' => $mapId,
            'sequence' => $input['sequence'],
            'title_checksum' => $input['title_checksum'],
            'outcome_set_checksum' => $input['outcome_set_checksum'],
            'planned_minutes' => $input['planned_minutes'],
            'starts_on' => $input['starts_on'],
            'ends_on' => $input['ends_on'],
        ], 'curriculum.unit.created', 'curriculum_unit', $input['outcome_set_checksum']);
    }

    public function createLessonPlan(User $actor, string $unitId, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.lesson.prepare');
        DB::table('curriculum_units')->where('id', $unitId)->firstOrFail();

        return $this->idempotentInsert($actor, 'lesson_plans', 'lesson_key_hash', $input['lesson_key'], [
            'curriculum_unit_id' => $unitId,
            'version' => $input['version'],
            'lesson_date' => $input['lesson_date'],
            'planned_minutes' => $input['planned_minutes'],
            'objective_checksum' => $input['objective_checksum'],
            'activity_checksum' => $input['activity_checksum'],
            'assessment_checksum' => $input['assessment_checksum'],
            'prepared_by_hash' => $this->actorHash($actor),
            'status' => 'pending_approval',
        ], 'curriculum.lesson.staged', 'lesson_plan', $input['objective_checksum']);
    }

    public function approveLessonPlan(User $actor, string $lessonId, array $input): object
    {
        Gate::forUser($actor)->authorize('curriculum.lesson.approve');

        return DB::transaction(function () use ($actor, $lessonId, $input): object {
            $lesson = DB::table('lesson_plans')->where('id', $lessonId)->lockForUpdate()->firstOrFail();
            if ($lesson->status !== 'pending_approval' || hash_equals($lesson->prepared_by_hash, $this->actorHash($actor))
                || ! hash_equals($lesson->objective_checksum, $input['objective_checksum'])
                || ! hash_equals($lesson->assessment_checksum, $input['assessment_checksum'])) {
                throw ValidationException::withMessages(['lesson' => 'Lesson-plan approval requires exact objectives, assessment and a different authorized reviewer.']);
            }
            DB::table('lesson_plans')->where('id', $lessonId)->update([
                'approved_by_hash' => $this->actorHash($actor), 'status' => 'approved', 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'curriculum.lesson.approved', 'lesson_plan', $lessonId, $input['approval_evidence_checksum']);

            return DB::table('lesson_plans')->where('id', $lessonId)->first();
        }, attempts: 3);
    }

    public function recordTeachingEvidence(User $actor, string $lessonId, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.lesson.deliver');
        $lesson = DB::table('lesson_plans')->where('id', $lessonId)->lockForUpdate()->firstOrFail();
        if ($lesson->status !== 'approved') {
            throw ValidationException::withMessages(['lesson' => 'Teaching evidence requires an approved lesson-plan version.']);
        }

        return $this->idempotentInsert($actor, 'teaching_evidence', 'evidence_key_hash', $input['evidence_key'], [
            'lesson_plan_id' => $lessonId,
            'delivery_status' => $input['delivery_status'],
            'actual_minutes' => $input['actual_minutes'],
            'attendance_snapshot_checksum' => $input['attendance_snapshot_checksum'],
            'evidence_checksum' => $input['evidence_checksum'],
            'recorded_by_hash' => $this->actorHash($actor),
            'occurred_at' => $input['occurred_at'],
        ], 'curriculum.teaching.recorded', 'teaching_evidence', $input['evidence_checksum']);
    }

    public function linkHomework(User $actor, string $lessonId, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.lesson.prepare');

        return $this->idempotentInsert($actor, 'curriculum_homework_links', 'homework_reference_hash', $input['homework_reference'], [
            'lesson_plan_id' => $lessonId,
            'outcome_set_checksum' => $input['outcome_set_checksum'],
            'rubric_checksum' => $input['rubric_checksum'],
            'due_at' => $input['due_at'],
        ], 'curriculum.homework.linked', 'homework_link', $input['outcome_set_checksum']);
    }

    public function observeLesson(User $actor, string $lessonId, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.observe');
        if ($this->actorHash($actor) === $this->hash($input['teacher_reference'])) {
            throw ValidationException::withMessages(['teacher_reference' => 'Academic observation requires an independent authorized observer.']);
        }

        return $this->idempotentInsert($actor, 'academic_observations', 'observation_key_hash', $input['observation_key'], [
            'lesson_plan_id' => $lessonId,
            'observer_hash' => $this->actorHash($actor),
            'teacher_hash' => $this->hash($input['teacher_reference']),
            'rubric_version' => $input['rubric_version'],
            'score_basis_points' => $input['score_basis_points'],
            'evidence_checksum' => $input['evidence_checksum'],
            'teacher_ack_status' => 'pending',
            'observed_at' => $input['observed_at'],
        ], 'curriculum.observation.recorded', 'academic_observation', $input['evidence_checksum']);
    }

    public function createRecoveryPlan(User $actor, string $mapId, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.recovery');
        if ($this->actorHash($actor) === $this->hash($input['owner_reference'])) {
            throw ValidationException::withMessages(['owner_reference' => 'Coverage recovery requires separate approval and execution ownership.']);
        }

        return $this->idempotentInsert($actor, 'coverage_recovery_plans', 'recovery_key_hash', $input['recovery_key'], [
            'curriculum_map_id' => $mapId,
            'gap_checksum' => $input['gap_checksum'],
            'action_checksum' => $input['action_checksum'],
            'owner_hash' => $this->hash($input['owner_reference']),
            'approved_by_hash' => $this->actorHash($actor),
            'target_basis_points' => $input['target_basis_points'],
            'status' => 'active',
            'due_on' => $input['due_on'],
        ], 'curriculum.recovery.approved', 'coverage_recovery', $input['action_checksum']);
    }

    public function createCalendarEvent(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.calendar');

        return $this->idempotentInsert($actor, 'academic_calendar_events', 'event_key_hash', $input['event_key'], [
            'academic_session_id' => $input['academic_session_id'],
            'event_type' => $input['event_type'],
            'audience_checksum' => $input['audience_checksum'],
            'event_checksum' => $input['event_checksum'],
            'starts_at' => $input['starts_at'],
            'ends_at' => $input['ends_at'],
            'timezone' => $input['timezone'],
            'status' => 'published',
        ], 'curriculum.calendar.published', 'academic_calendar_event', $input['event_checksum']);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('curriculum.reconcile');
        if ($input['control_count'] !== 22 || $input['passed_control_count'] !== 22 || $input['blocking_item_count'] !== 0) {
            throw ValidationException::withMessages(['control_count' => 'Curriculum reconciliation requires exact control totals and zero blockers.']);
        }

        return $this->idempotentInsert($actor, 'curriculum_reconciliations', 'reconciliation_key_hash', $input['reconciliation_key'], [
            'snapshot_checksum' => $input['snapshot_checksum'],
            'framework_count' => $input['framework_count'],
            'outcome_count' => $input['outcome_count'],
            'map_count' => $input['map_count'],
            'unit_count' => $input['unit_count'],
            'lesson_count' => $input['lesson_count'],
            'teaching_evidence_count' => $input['teaching_evidence_count'],
            'observation_count' => $input['observation_count'],
            'recovery_plan_count' => $input['recovery_plan_count'],
            'calendar_event_count' => $input['calendar_event_count'],
            'control_count' => 22,
            'passed_control_count' => 22,
            'blocking_item_count' => 0,
            'verified_by_hash' => $this->actorHash($actor),
            'verified_at' => $input['verified_at'],
        ], 'curriculum.reconciliation.verified', 'curriculum_reconciliation', $input['snapshot_checksum']);
    }

    private function idempotentInsert(User $actor, string $table, string $keyColumn, string $rawKey, array $values, string $event, string $type, string $checksum): array
    {
        return DB::transaction(function () use ($actor, $table, $keyColumn, $rawKey, $values, $event, $type, $checksum): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($rawKey);
            $existing = DB::table($table)->where('tenant_id', $tenantId)->where($keyColumn, $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }

            return $this->insert($actor, $table, [$keyColumn => $keyHash, ...$values], $event, $type, $checksum);
        }, attempts: 3);
    }

    private function insert(User $actor, string $table, array $values, string $event, string $type, string $checksum): array
    {
        $id = (string) Str::uuid();
        DB::table($table)->insert([
            'id' => $id,
            'tenant_id' => $this->tenantContext->tenantId(),
            ...$values,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->receipt($actor, $event, $type, $id, $checksum);

        return ['data' => DB::table($table)->where('id', $id)->first(), 'replayed' => false];
    }

    private function receipt(User $actor, string $event, string $type, string $id, string $checksum): void
    {
        DB::table('curriculum_audit_receipts')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_code' => $event,
            'aggregate_type' => $type,
            'aggregate_id' => $id,
            'actor_hash' => $this->actorHash($actor),
            'evidence_checksum' => $checksum,
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function actorHash(User $actor): string
    {
        return $this->hash((string) $actor->getAuthIdentifier());
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
