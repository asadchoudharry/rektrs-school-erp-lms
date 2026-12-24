<?php

namespace App\Domain\CampusSafety;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedCampusSafetyOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('campus_safety.read');
        $query = DB::table('campus_safety_incidents')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderByDesc('opened_at');
        foreach (['campus_id', 'severity', 'command_state'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function stagePolicy(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['policy_key']);
            $existing = DB::table('campus_safety_policy_versions')
                ->where('tenant_id', $tenantId)->where('policy_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->incident_rules_checksum, $input['incident_rules_checksum'])) {
                    throw ValidationException::withMessages(['policy_key' => 'Campus-safety policy replay conflicts with governed evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $latest = (int) DB::table('campus_safety_policy_versions')->where('tenant_id', $tenantId)->max('version');
            if ($input['version'] !== $latest + 1) {
                throw ValidationException::withMessages(['version' => 'Campus-safety policy versions must advance monotonically without gaps.']);
            }
            $id = (string) Str::uuid7();
            DB::table('campus_safety_policy_versions')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'version' => $input['version'],
                'policy_key_hash' => $keyHash, 'accountability_sla_minutes' => $input['accountability_sla_minutes'],
                'missing_person_sla_minutes' => $input['missing_person_sla_minutes'],
                'incident_rules_checksum' => $input['incident_rules_checksum'],
                'reunification_rules_checksum' => $input['reunification_rules_checksum'],
                'public_update_rules_checksum' => $input['public_update_rules_checksum'],
                'requested_by_hash' => $this->actorHash($actor), 'status' => 'pending_approval',
                'effective_at' => $input['effective_at'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'campus_safety.policy.staged', 'safety_policy', $id, $input['incident_rules_checksum']);

            return ['data' => DB::table('campus_safety_policy_versions')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function approvePolicy(User $actor, string $policyId, array $input): object
    {
        Gate::forUser($actor)->authorize('campus_safety.approve');

        return DB::transaction(function () use ($actor, $policyId, $input): object {
            $policy = DB::table('campus_safety_policy_versions')->where('id', $policyId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($policy->status !== 'pending_approval' || hash_equals($policy->requested_by_hash, $actorHash)
                || ! hash_equals($policy->incident_rules_checksum, $input['incident_rules_checksum'])
                || ! hash_equals($policy->reunification_rules_checksum, $input['reunification_rules_checksum'])
                || ! hash_equals($policy->public_update_rules_checksum, $input['public_update_rules_checksum'])) {
                throw ValidationException::withMessages(['policy' => 'Campus-safety policy approval requires exact evidence and a different authorized actor.']);
            }
            DB::table('campus_safety_policy_versions')->where('tenant_id', $this->tenantContext->tenantId())
                ->where('status', 'published')->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('campus_safety_policy_versions')->where('id', $policyId)->update([
                'approved_by_hash' => $actorHash, 'status' => 'published', 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'campus_safety.policy.published', 'safety_policy', $policyId, $input['approval_evidence_checksum']);

            return DB::table('campus_safety_policy_versions')->where('id', $policyId)->first();
        }, attempts: 3);
    }

    public function registerRiskPlan(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.plan');

        return $this->idempotentInsert($actor, 'campus_safety_risk_plans', 'plan_key_hash', $input['plan_key'], [
            'campus_id' => $input['campus_id'], 'hazard_code' => $input['hazard_code'],
            'zone_roster_checksum' => $input['zone_roster_checksum'], 'route_map_checksum' => $input['route_map_checksum'],
            'contact_tree_checksum' => $input['contact_tree_checksum'], 'approved_by_hash' => $this->actorHash($actor),
            'review_due_on' => $input['review_due_on'], 'status' => 'active',
        ], 'campus_safety.plan.registered', 'risk_plan', $input['zone_roster_checksum']);
    }

    public function scheduleDrill(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.drill');
        $this->activePlan($input['risk_plan_id'], $input['campus_id']);

        return $this->idempotentInsert($actor, 'campus_safety_drills', 'drill_key_hash', $input['drill_key'], [
            'campus_id' => $input['campus_id'], 'risk_plan_id' => $input['risk_plan_id'],
            'drill_type' => $input['drill_type'], 'status' => 'scheduled',
            'initiated_by_hash' => $this->actorHash($actor), 'scheduled_at' => $input['scheduled_at'],
        ], 'campus_safety.drill.scheduled', 'safety_drill', $input['schedule_checksum']);
    }

    public function completeDrill(User $actor, string $drillId, array $input): object
    {
        Gate::forUser($actor)->authorize('campus_safety.drill');

        return DB::transaction(function () use ($actor, $drillId, $input): object {
            $drill = DB::table('campus_safety_drills')->where('id', $drillId)->lockForUpdate()->firstOrFail();
            if (! in_array($drill->status, ['scheduled', 'active'], true)) {
                throw ValidationException::withMessages(['drill' => 'Only a scheduled or active drill can be completed.']);
            }
            $expected = 0;
            $accounted = 0;
            foreach ($input['observations'] as $observation) {
                if ($observation['expected_count'] !== $observation['accounted_count'] + $observation['exception_count']) {
                    throw ValidationException::withMessages(['observations' => 'Every drill zone must balance expected, accounted and exception totals.']);
                }
                $expected += $observation['expected_count'];
                $accounted += $observation['accounted_count'] + $observation['exception_count'];
                DB::table('campus_safety_drill_observations')->updateOrInsert(
                    ['tenant_id' => $this->tenantContext->tenantId(), 'drill_id' => $drillId, 'zone_code' => $observation['zone_code']],
                    ['id' => (string) Str::uuid7(), 'expected_count' => $observation['expected_count'],
                        'accounted_count' => $observation['accounted_count'], 'exception_count' => $observation['exception_count'],
                        'observer_hash' => $this->actorHash($actor), 'evidence_checksum' => $observation['evidence_checksum'],
                        'observed_at' => $input['completed_at'], 'created_at' => now(), 'updated_at' => now()],
                );
            }
            if ($expected !== $accounted) {
                throw ValidationException::withMessages(['observations' => 'Drill completion requires exact campus accountability.']);
            }
            DB::table('campus_safety_drills')->where('id', $drillId)->update([
                'status' => 'completed', 'started_at' => $input['started_at'], 'completed_at' => $input['completed_at'],
                'completion_checksum' => $input['completion_checksum'], 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'campus_safety.drill.completed', 'safety_drill', $drillId, $input['completion_checksum']);

            return DB::table('campus_safety_drills')->where('id', $drillId)->first();
        }, attempts: 3);
    }

    public function openIncident(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.command');
        $this->activePlan($input['risk_plan_id'], $input['campus_id']);

        return DB::transaction(function () use ($actor, $input): array {
            $keyHash = $this->hash($input['incident_key']);
            $existing = DB::table('campus_safety_incidents')->where('tenant_id', $this->tenantContext->tenantId())
                ->where('incident_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('campus_safety_incidents')->insert([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), 'campus_id' => $input['campus_id'],
                'risk_plan_id' => $input['risk_plan_id'], 'incident_key_hash' => $keyHash,
                'incident_type' => $input['incident_type'], 'severity' => $input['severity'],
                'command_state' => 'opened', 'commander_hash' => $this->actorHash($actor),
                'summary_checksum' => $input['summary_checksum'], 'opened_at' => $input['opened_at'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('campus_safety_incident_events')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenantContext->tenantId(), 'incident_id' => $id,
                'sequence' => 1, 'transition_code' => 'opened', 'actor_hash' => $this->actorHash($actor),
                'evidence_checksum' => $input['summary_checksum'], 'occurred_at' => $input['opened_at'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'campus_safety.incident.opened', 'safety_incident', $id, $input['summary_checksum']);

            return ['data' => DB::table('campus_safety_incidents')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function transitionIncident(User $actor, string $incidentId, array $input): object
    {
        Gate::forUser($actor)->authorize('campus_safety.command');

        return DB::transaction(function () use ($actor, $incidentId, $input): object {
            $incident = DB::table('campus_safety_incidents')->where('id', $incidentId)->lockForUpdate()->firstOrFail();
            $latest = (int) DB::table('campus_safety_incident_events')->where('incident_id', $incidentId)->max('sequence');
            if ($input['sequence'] !== $latest + 1) {
                throw ValidationException::withMessages(['sequence' => 'Campus-safety incident events must be strictly monotonic.']);
            }
            $allowed = [
                'opened' => ['command_active'], 'command_active' => ['accountability_active', 'stabilized'],
                'accountability_active' => ['reunification_active', 'stabilized'],
                'reunification_active' => ['stabilized'], 'stabilized' => ['resolved'],
            ];
            if (! in_array($input['transition_code'], $allowed[$incident->command_state] ?? [], true)) {
                throw ValidationException::withMessages(['transition_code' => 'Campus-safety command transition is not allowed from the current state.']);
            }
            if ($input['transition_code'] === 'resolved' && $this->unresolvedPeople($incidentId) > 0) {
                throw ValidationException::withMessages(['transition_code' => 'An incident cannot resolve while a missing-person case remains open.']);
            }
            DB::table('campus_safety_incident_events')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenantContext->tenantId(), 'incident_id' => $incidentId,
                'sequence' => $input['sequence'], 'transition_code' => $input['transition_code'],
                'actor_hash' => $this->actorHash($actor), 'evidence_checksum' => $input['evidence_checksum'],
                'occurred_at' => $input['occurred_at'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('campus_safety_incidents')->where('id', $incidentId)->update([
                'command_state' => $input['transition_code'],
                'resolved_at' => $input['transition_code'] === 'resolved' ? $input['occurred_at'] : null,
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'campus_safety.incident.transitioned', 'safety_incident', $incidentId, $input['evidence_checksum']);

            return DB::table('campus_safety_incidents')->where('id', $incidentId)->first();
        }, attempts: 3);
    }

    public function captureAccountability(User $actor, string $incidentId, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.accountability');
        if ($input['expected_count'] !== $input['safe_count'] + $input['assisted_count'] + $input['missing_count'] + $input['unknown_count']) {
            throw ValidationException::withMessages(['expected_count' => 'Accountability snapshot must balance safe, assisted, missing and unknown totals exactly.']);
        }

        return $this->idempotentInsert($actor, 'campus_safety_accountability_snapshots', 'snapshot_key_hash', $input['snapshot_key'], [
            'incident_id' => $incidentId, 'expected_count' => $input['expected_count'], 'safe_count' => $input['safe_count'],
            'assisted_count' => $input['assisted_count'], 'missing_count' => $input['missing_count'],
            'unknown_count' => $input['unknown_count'], 'roster_checksum' => $input['roster_checksum'],
            'captured_by_hash' => $this->actorHash($actor), 'captured_at' => $input['captured_at'],
        ], 'campus_safety.accountability.captured', 'accountability_snapshot', $input['roster_checksum']);
    }

    public function recordMissingPerson(User $actor, string $incidentId, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.accountability');
        $snapshot = DB::table('campus_safety_accountability_snapshots')->where('id', $input['source_snapshot_id'])
            ->where('incident_id', $incidentId)->firstOrFail();
        if ((int) $snapshot->missing_count < 1) {
            throw ValidationException::withMessages(['source_snapshot_id' => 'Missing-person escalation requires a snapshot with a missing count.']);
        }

        return DB::transaction(function () use ($actor, $incidentId, $input): array {
            $personHash = $this->hash($input['person_reference']);
            $existing = DB::table('campus_safety_missing_person_cases')->where('incident_id', $incidentId)
                ->where('person_reference_hash', $personHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('campus_safety_missing_person_cases')->insert([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), 'incident_id' => $incidentId,
                'source_snapshot_id' => $input['source_snapshot_id'], 'person_reference_hash' => $personHash,
                'assigned_to_hash' => $this->hash($input['assigned_to_reference']), 'status' => $input['status'],
                'resolution_checksum' => $input['resolution_checksum'] ?? null, 'opened_at' => $input['opened_at'],
                'resolved_at' => $input['resolved_at'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'campus_safety.missing_person.recorded', 'missing_person_case', $id, $input['evidence_checksum']);

            return ['data' => DB::table('campus_safety_missing_person_cases')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function openReunification(User $actor, string $incidentId, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.reunification');

        return $this->idempotentInsert($actor, 'campus_safety_reunification_sessions', 'session_key_hash', $input['session_key'], [
            'incident_id' => $incidentId, 'site_code' => $input['site_code'],
            'guardian_rules_checksum' => $input['guardian_rules_checksum'], 'status' => 'open',
            'opened_at' => $input['opened_at'],
        ], 'campus_safety.reunification.opened', 'reunification_session', $input['guardian_rules_checksum']);
    }

    public function recordRelease(User $actor, string $sessionId, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.reunification');
        $session = DB::table('campus_safety_reunification_sessions')->where('id', $sessionId)->lockForUpdate()->firstOrFail();
        if ($session->status !== 'open' || empty($input['authority_evidence_checksum'])) {
            throw ValidationException::withMessages(['session' => 'Reunification release requires an open session and verified guardian authority evidence.']);
        }

        return DB::transaction(function () use ($actor, $sessionId, $input): array {
            $studentHash = $this->hash($input['student_reference']);
            $existing = DB::table('campus_safety_reunification_receipts')->where('session_id', $sessionId)
                ->where('student_reference_hash', $studentHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('campus_safety_reunification_receipts')->insert([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), 'session_id' => $sessionId,
                'student_reference_hash' => $studentHash, 'authority_reference_hash' => $this->hash($input['authority_reference']),
                'authority_evidence_checksum' => $input['authority_evidence_checksum'],
                'release_checksum' => $input['release_checksum'], 'released_by_hash' => $this->actorHash($actor),
                'released_at' => $input['released_at'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'campus_safety.reunification.released', 'reunification_receipt', $id, $input['release_checksum']);

            return ['data' => DB::table('campus_safety_reunification_receipts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function issuePublicUpdate(User $actor, string $incidentId, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.communicate');
        if (hash_equals($this->actorHash($actor), $this->hash($input['prepared_by_reference']))) {
            throw ValidationException::withMessages(['prepared_by_reference' => 'Emergency public updates require a separate authorized approver.']);
        }

        return $this->idempotentInsert($actor, 'campus_safety_public_updates', 'update_key_hash', $input['update_key'], [
            'incident_id' => $incidentId, 'audience_code' => $input['audience_code'],
            'channel_set_checksum' => $input['channel_set_checksum'], 'message_checksum' => $input['message_checksum'],
            'approved_by_hash' => $this->actorHash($actor), 'issued_at' => $input['issued_at'],
        ], 'campus_safety.public_update.issued', 'public_update', $input['message_checksum']);
    }

    public function closeAfterAction(User $actor, string $incidentId, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.review');
        $incident = DB::table('campus_safety_incidents')->where('id', $incidentId)->lockForUpdate()->firstOrFail();
        if ($incident->command_state !== 'resolved' || hash_equals($this->actorHash($actor), $this->hash($input['owner_reference']))) {
            throw ValidationException::withMessages(['incident' => 'After-action closure requires a resolved incident and independent approval.']);
        }

        return $this->idempotentInsert($actor, 'campus_safety_after_action_reviews', 'incident_id', $incidentId, [
            'incident_id' => $incidentId, 'findings_checksum' => $input['findings_checksum'],
            'actions_checksum' => $input['actions_checksum'], 'owner_hash' => $this->hash($input['owner_reference']),
            'approved_by_hash' => $this->actorHash($actor), 'due_on' => $input['due_on'], 'closed_at' => $input['closed_at'],
        ], 'campus_safety.after_action.closed', 'after_action_review', $input['actions_checksum'], hashKey: false);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('campus_safety.reconcile');
        if ($input['control_count'] !== 21 || $input['passed_control_count'] !== 21 || $input['blocking_item_count'] !== 0) {
            throw ValidationException::withMessages(['controls' => 'Campus-safety reconciliation requires exact control totals and zero blockers.']);
        }

        return $this->idempotentInsert($actor, 'campus_safety_reconciliations', 'reconciliation_key_hash', $input['reconciliation_key'], [
            'snapshot_checksum' => $input['snapshot_checksum'], 'plan_count' => $input['plan_count'],
            'drill_count' => $input['drill_count'], 'incident_count' => $input['incident_count'],
            'accountability_snapshot_count' => $input['accountability_snapshot_count'],
            'missing_person_count' => $input['missing_person_count'],
            'reunification_receipt_count' => $input['reunification_receipt_count'],
            'public_update_count' => $input['public_update_count'], 'after_action_count' => $input['after_action_count'],
            'control_count' => 21, 'passed_control_count' => 21, 'blocking_item_count' => 0,
            'verified_by_hash' => $this->actorHash($actor), 'verified_at' => $input['verified_at'],
        ], 'campus_safety.reconciliation.recorded', 'safety_reconciliation', $input['snapshot_checksum']);
    }

    private function idempotentInsert(
        User $actor,
        string $table,
        string $keyColumn,
        string $key,
        array $values,
        string $event,
        string $type,
        string $checksum,
        bool $hashKey = true,
    ): array {
        return DB::transaction(function () use ($actor, $table, $keyColumn, $key, $values, $event, $type, $checksum, $hashKey): array {
            $keyValue = $hashKey ? $this->hash($key) : $key;
            $existing = DB::table($table)->where('tenant_id', $this->tenantContext->tenantId())
                ->where($keyColumn, $keyValue)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table($table)->insert(array_merge([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), $keyColumn => $keyValue,
                'created_at' => now(), 'updated_at' => now(),
            ], $values));
            $this->receipt($actor, $event, $type, $id, $checksum);

            return ['data' => DB::table($table)->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    private function activePlan(string $planId, string $campusId): object
    {
        $plan = DB::table('campus_safety_risk_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
        if ($plan->status !== 'active' || $plan->campus_id !== $campusId || Carbon::parse($plan->review_due_on)->isPast()) {
            throw ValidationException::withMessages(['risk_plan_id' => 'Campus incident and drill execution require an active, campus-scoped, in-review risk plan.']);
        }

        return $plan;
    }

    private function unresolvedPeople(string $incidentId): int
    {
        return DB::table('campus_safety_missing_person_cases')->where('incident_id', $incidentId)
            ->where('status', 'open')->count();
    }

    private function receipt(User $actor, string $event, string $type, string $id, string $checksum): void
    {
        DB::table('campus_safety_audit_receipts')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenantContext->tenantId(),
            'event_code' => $event, 'aggregate_type' => $type, 'aggregate_id' => $id,
            'actor_hash' => $this->actorHash($actor), 'evidence_checksum' => $checksum,
            'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function hash(string $value): string
    {
        return hash('sha256', trim(mb_strtolower($value)));
    }

    private function actorHash(User $actor): string
    {
        return hash('sha256', $this->tenantContext->tenantId().'|'.$actor->getAuthIdentifier());
    }
}
