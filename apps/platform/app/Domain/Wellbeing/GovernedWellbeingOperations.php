<?php

namespace App\Domain\Wellbeing;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedWellbeingOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('wellbeing.read');

        $query = DB::table('wellbeing_intervention_plans')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderByDesc('created_at');
        foreach (['status', 'source_type'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function stagePolicy(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['policy_key']);
            $actorHash = $this->actorHash($actor);

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["wellbeing-policy-version:{$tenantId}"],
            );
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["wellbeing-policy-key:{$tenantId}:{$keyHash}"],
            );

            $existing = DB::table('wellbeing_policy_versions')
                ->where('tenant_id', $tenantId)
                ->where('policy_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $effectiveMatches = ($existing->effective_at === null && empty($input['effective_at']))
                    || ($existing->effective_at !== null
                        && ! empty($input['effective_at'])
                        && Carbon::parse($existing->effective_at)->equalTo(Carbon::parse($input['effective_at'])));

                if ((int) $existing->version !== (int) $input['version']
                    || (int) $existing->clinical_retention_days !== (int) $input['clinical_retention_days']
                    || (int) $existing->safeguarding_retention_days !== (int) $input['safeguarding_retention_days']
                    || ! hash_equals($existing->safeguarding_thresholds_checksum, $input['safeguarding_thresholds_checksum'])
                    || ! hash_equals($existing->consent_rules_checksum, $input['consent_rules_checksum'])
                    || ! hash_equals($existing->disclosure_rules_checksum, $input['disclosure_rules_checksum'])
                    || ! hash_equals($existing->requested_by_hash, $actorHash)
                    || ! $effectiveMatches) {
                    throw ValidationException::withMessages([
                        'policy_key' => 'Wellbeing-policy replay has conflicting version, retention, requester or evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $latestVersion = (int) DB::table('wellbeing_policy_versions')
                ->where('tenant_id', $tenantId)
                ->max('version');
            if ($input['version'] !== $latestVersion + 1) {
                throw ValidationException::withMessages([
                    'version' => 'Wellbeing policy versions must advance monotonically without gaps.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_policy_versions')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'policy_key_hash' => $keyHash,
                'version' => $input['version'],
                'clinical_retention_days' => $input['clinical_retention_days'],
                'safeguarding_retention_days' => $input['safeguarding_retention_days'],
                'safeguarding_thresholds_checksum' => $input['safeguarding_thresholds_checksum'],
                'consent_rules_checksum' => $input['consent_rules_checksum'],
                'disclosure_rules_checksum' => $input['disclosure_rules_checksum'],
                'requested_by_hash' => $actorHash,
                'status' => 'pending_approval',
                'effective_at' => $input['effective_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.policy.staged', 'wellbeing_policy', $id, $input['consent_rules_checksum']);

            return ['data' => DB::table('wellbeing_policy_versions')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function approvePolicy(User $actor, string $policyId, array $input): object
    {
        Gate::forUser($actor)->authorize('wellbeing.approve');

        return DB::transaction(function () use ($actor, $policyId, $input): object {
            $tenantId = $this->tenantContext->tenantId();
            $policy = DB::table('wellbeing_policy_versions')
                ->where('tenant_id', $tenantId)
                ->where('id', $policyId)
                ->lockForUpdate()
                ->firstOrFail();
            $actorHash = $this->actorHash($actor);

            if ($policy->status === 'published') {
                $receipt = DB::table('wellbeing_audit_receipts')
                    ->where('tenant_id', $tenantId)
                    ->where('event_code', 'wellbeing.policy.published')
                    ->where('aggregate_type', 'wellbeing_policy')
                    ->where('aggregate_id', $policyId)
                    ->where('actor_hash', $actorHash)
                    ->where('evidence_checksum', $input['approval_evidence_checksum'])
                    ->first();

                if ($receipt !== null
                    && hash_equals((string) $policy->approved_by_hash, $actorHash)
                    && hash_equals($policy->consent_rules_checksum, $input['consent_rules_checksum'])
                    && hash_equals($policy->disclosure_rules_checksum, $input['disclosure_rules_checksum'])) {
                    return $policy;
                }

                throw ValidationException::withMessages([
                    'policy' => 'Wellbeing policy approval replay has conflicting approver or evidence.',
                ]);
            }

            if ($policy->status !== 'pending_approval'
                || hash_equals($policy->requested_by_hash, $actorHash)
                || ! hash_equals($policy->consent_rules_checksum, $input['consent_rules_checksum'])
                || ! hash_equals($policy->disclosure_rules_checksum, $input['disclosure_rules_checksum'])) {
                throw ValidationException::withMessages([
                    'policy' => 'Wellbeing policy approval requires exact evidence and a different authorized actor.',
                ]);
            }

            DB::table('wellbeing_policy_versions')
                ->where('tenant_id', $tenantId)
                ->where('status', 'published')
                ->where('id', '<>', $policyId)
                ->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('wellbeing_policy_versions')->where('id', $policyId)->update([
                'approved_by_hash' => $actorHash,
                'status' => 'published',
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.policy.published', 'wellbeing_policy', $policyId, $input['approval_evidence_checksum']);

            return DB::table('wellbeing_policy_versions')->where('id', $policyId)->first();
        }, attempts: 3);
    }

    public function upsertMedicalProfile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.clinical');
        $studentHash = $this->hash($input['student_reference']);

        return DB::transaction(function () use ($actor, $input, $studentHash): array {
            $existing = DB::table('wellbeing_medical_profiles')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('student_reference_hash', $studentHash)
                ->lockForUpdate()
                ->first();
            if ($existing && hash_equals($existing->profile_checksum, $input['profile_checksum'])) {
                return ['data' => $existing, 'replayed' => true];
            }

            $id = $existing?->id ?? (string) Str::uuid7();
            DB::table('wellbeing_medical_profiles')->updateOrInsert(
                ['id' => $id],
                [
                    'tenant_id' => $this->tenantContext->tenantId(),
                    'campus_id' => $input['campus_id'] ?? null,
                    'student_reference_hash' => $studentHash,
                    'profile_checksum' => $input['profile_checksum'],
                    'emergency_protocol_checksum' => $input['emergency_protocol_checksum'],
                    'access_tier' => $input['access_tier'],
                    'status' => 'active',
                    'reviewed_at' => $input['reviewed_at'],
                    'expires_at' => $input['expires_at'],
                    'created_at' => $existing?->created_at ?? now(),
                    'updated_at' => now(),
                ],
            );
            $this->receipt($actor, 'wellbeing.medical_profile.recorded', 'medical_profile', $id, $input['profile_checksum']);

            return ['data' => DB::table('wellbeing_medical_profiles')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordConsent(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.manage');
        $studentHash = $this->hash($input['student_reference']);
        $guardianHash = $this->hash($input['guardian_reference']);

        return DB::transaction(function () use ($actor, $input, $studentHash, $guardianHash): array {
            $existing = DB::table('wellbeing_consent_receipts')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('student_reference_hash', $studentHash)
                ->where('purpose_code', $input['purpose_code'])
                ->where('consent_checksum', $input['consent_checksum'])
                ->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            if (! empty($input['expires_at'])
                && Carbon::parse($input['expires_at'])->lessThanOrEqualTo(Carbon::parse($input['effective_at']))) {
                throw ValidationException::withMessages(['expires_at' => 'Consent expiry must follow its effective time.']);
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_consent_receipts')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'student_reference_hash' => $studentHash,
                'guardian_reference_hash' => $guardianHash,
                'purpose_code' => $input['purpose_code'],
                'consent_checksum' => $input['consent_checksum'],
                'status' => $input['status'],
                'effective_at' => $input['effective_at'],
                'expires_at' => $input['expires_at'] ?? null,
                'revoked_at' => $input['status'] === 'revoked' ? ($input['revoked_at'] ?? now()) : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.consent.recorded', 'wellbeing_consent', $id, $input['consent_checksum']);

            return ['data' => DB::table('wellbeing_consent_receipts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordClinicEncounter(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.clinical');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $studentHash = $this->hash($input['student_reference']);
            $actorHash = $this->actorHash($actor);
            $keyHash = $this->hash($input['encounter_key']);
            $symptomCodes = array_values(array_unique($input['symptom_codes']));

            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["wellbeing-clinic:{$tenantId}:{$keyHash}"],
            );

            $existing = DB::table('wellbeing_clinic_encounters')
                ->where('tenant_id', $tenantId)
                ->where('encounter_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $storedSymptoms = json_decode((string) $existing->symptom_codes, true);
                $storedSymptoms = is_array($storedSymptoms) ? array_values($storedSymptoms) : [];
                $emergencyOverride = (bool) ($input['emergency_override'] ?? false);
                $followUpMatches = ($existing->follow_up_due_at === null && empty($input['follow_up_due_at']))
                    || ($existing->follow_up_due_at !== null
                        && ! empty($input['follow_up_due_at'])
                        && Carbon::parse($existing->follow_up_due_at)->equalTo(Carbon::parse($input['follow_up_due_at'])));
                $protocolMatches = ($existing->emergency_protocol_checksum === null && empty($input['emergency_protocol_checksum']))
                    || ($existing->emergency_protocol_checksum !== null
                        && ! empty($input['emergency_protocol_checksum'])
                        && hash_equals($existing->emergency_protocol_checksum, $input['emergency_protocol_checksum']));

                if (! hash_equals($existing->student_reference_hash, $studentHash)
                    || ! hash_equals($existing->recorded_by_hash, $actorHash)
                    || $storedSymptoms !== $symptomCodes
                    || $existing->action_code !== $input['action_code']
                    || $existing->disposition_code !== $input['disposition_code']
                    || ! hash_equals($existing->note_checksum, $input['note_checksum'])
                    || $existing->guardian_notification_status !== $input['guardian_notification_status']
                    || (bool) $existing->emergency_override !== $emergencyOverride
                    || ! $protocolMatches
                    || ! Carbon::parse($existing->occurred_at)->equalTo(Carbon::parse($input['occurred_at']))
                    || ! $followUpMatches) {
                    throw ValidationException::withMessages([
                        'encounter_key' => 'Clinic-encounter replay has conflicting learner, actor, clinical or emergency evidence.',
                    ]);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $activeConsent = DB::table('wellbeing_consent_receipts')
                ->where('tenant_id', $tenantId)
                ->where('student_reference_hash', $studentHash)
                ->where('purpose_code', 'school_clinic_care')
                ->where('status', 'active')
                ->where(function ($query): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                })
                ->exists();
            $emergencyOverride = (bool) ($input['emergency_override'] ?? false);
            if (! $activeConsent && (! $emergencyOverride || empty($input['emergency_protocol_checksum']))) {
                throw ValidationException::withMessages([
                    'consent' => 'Clinic encounters require active consent or a checksum-bound emergency override.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_clinic_encounters')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'campus_id' => $input['campus_id'] ?? null,
                'encounter_key_hash' => $keyHash,
                'student_reference_hash' => $studentHash,
                'recorded_by_hash' => $actorHash,
                'symptom_codes' => json_encode($symptomCodes, JSON_THROW_ON_ERROR),
                'action_code' => $input['action_code'],
                'disposition_code' => $input['disposition_code'],
                'note_checksum' => $input['note_checksum'],
                'guardian_notification_status' => $input['guardian_notification_status'],
                'emergency_override' => $emergencyOverride,
                'emergency_protocol_checksum' => $input['emergency_protocol_checksum'] ?? null,
                'occurred_at' => $input['occurred_at'],
                'follow_up_due_at' => $input['follow_up_due_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.clinic_encounter.recorded', 'clinic_encounter', $id, $input['note_checksum']);

            return ['data' => DB::table('wellbeing_clinic_encounters')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function openSafeguardingCase(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.safeguarding');

        return DB::transaction(function () use ($actor, $input): array {
            $keyHash = $this->hash($input['case_key']);
            $existing = DB::table('wellbeing_safeguarding_cases')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('case_key_hash', $keyHash)
                ->first();
            if ($existing) {
                if (! hash_equals($existing->summary_checksum, $input['summary_checksum'])) {
                    throw ValidationException::withMessages(['case_key' => 'Safeguarding-case replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_safeguarding_cases')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'campus_id' => $input['campus_id'] ?? null,
                'case_key_hash' => $keyHash,
                'subject_reference_hash' => $this->hash($input['subject_reference']),
                'category_code' => $input['category_code'],
                'risk_level' => $input['risk_level'],
                'summary_checksum' => $input['summary_checksum'],
                'owner_reference_hash' => $this->hash($input['owner_reference']),
                'opened_by_hash' => $this->actorHash($actor),
                'status' => 'open',
                'retention_hold' => in_array($input['risk_level'], ['high', 'critical'], true),
                'occurred_at' => $input['occurred_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('wellbeing_safeguarding_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantContext->tenantId(),
                'case_id' => $id,
                'sequence' => 1,
                'transition_code' => 'opened',
                'actor_hash' => $this->actorHash($actor),
                'evidence_checksum' => $input['summary_checksum'],
                'occurred_at' => $input['occurred_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.safeguarding_case.opened', 'safeguarding_case', $id, $input['summary_checksum']);

            return ['data' => DB::table('wellbeing_safeguarding_cases')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function transitionSafeguardingCase(User $actor, string $caseId, array $input): object
    {
        Gate::forUser($actor)->authorize('wellbeing.safeguarding');

        return DB::transaction(function () use ($actor, $caseId, $input): object {
            $case = DB::table('wellbeing_safeguarding_cases')->where('id', $caseId)->lockForUpdate()->firstOrFail();
            $events = DB::table('wellbeing_safeguarding_events')->where('case_id', $caseId)->orderBy('sequence')->get();
            $expectedSequence = $events->count() + 1;
            if ($input['sequence'] !== $expectedSequence) {
                throw ValidationException::withMessages([
                    'sequence' => 'Safeguarding events must be strictly monotonic.',
                ]);
            }

            $allowed = [
                'open' => ['triaged'],
                'triaged' => ['referred', 'monitoring'],
                'referred' => ['monitoring'],
                'monitoring' => ['closed'],
                'closed' => [],
            ];
            if (! in_array($input['transition_code'], $allowed[$case->status] ?? [], true)) {
                throw ValidationException::withMessages(['transition_code' => 'Safeguarding transition is not allowed from the current state.']);
            }
            $actorHash = $this->actorHash($actor);
            if ($input['transition_code'] === 'closed' && hash_equals($case->opened_by_hash, $actorHash)) {
                throw ValidationException::withMessages([
                    'actor' => 'Safeguarding closure requires a separate authorized actor.',
                ]);
            }

            DB::table('wellbeing_safeguarding_events')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->tenantContext->tenantId(),
                'case_id' => $caseId,
                'sequence' => $input['sequence'],
                'transition_code' => $input['transition_code'],
                'actor_hash' => $actorHash,
                'evidence_checksum' => $input['evidence_checksum'],
                'occurred_at' => $input['occurred_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('wellbeing_safeguarding_cases')->where('id', $caseId)->update([
                'status' => $input['transition_code'],
                'approved_closure_by_hash' => $input['transition_code'] === 'closed' ? $actorHash : null,
                'closed_at' => $input['transition_code'] === 'closed' ? $input['occurred_at'] : null,
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.safeguarding_case.transitioned', 'safeguarding_case', $caseId, $input['evidence_checksum']);

            return DB::table('wellbeing_safeguarding_cases')->where('id', $caseId)->first();
        }, attempts: 3);
    }

    public function recordBehaviourIncident(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.behaviour');

        return DB::transaction(function () use ($actor, $input): array {
            $keyHash = $this->hash($input['incident_key']);
            $existing = DB::table('wellbeing_behaviour_incidents')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('incident_key_hash', $keyHash)
                ->first();
            if ($existing) {
                if (! hash_equals($existing->description_checksum, $input['description_checksum'])) {
                    throw ValidationException::withMessages(['incident_key' => 'Behaviour-incident replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $actorHash = $this->actorHash($actor);
            $reviewerHash = isset($input['reviewer_reference']) ? $this->hash($input['reviewer_reference']) : null;
            if (in_array($input['severity'], ['medium', 'high', 'critical'], true)
                && (! $reviewerHash || hash_equals($reviewerHash, $actorHash))) {
                throw ValidationException::withMessages([
                    'reviewer_reference' => 'Behaviour review requires a different authorized actor for medium, high or critical incidents.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_behaviour_incidents')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'campus_id' => $input['campus_id'] ?? null,
                'incident_key_hash' => $keyHash,
                'student_reference_hash' => $this->hash($input['student_reference']),
                'category_code' => $input['category_code'],
                'severity' => $input['severity'],
                'points_delta' => $input['points_delta'],
                'description_checksum' => $input['description_checksum'],
                'reported_by_hash' => $actorHash,
                'reviewed_by_hash' => $reviewerHash,
                'status' => $reviewerHash ? 'reviewed' : 'recorded',
                'guardian_ack_status' => $input['guardian_ack_status'],
                'occurred_at' => $input['occurred_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.behaviour_incident.recorded', 'behaviour_incident', $id, $input['description_checksum']);

            return ['data' => DB::table('wellbeing_behaviour_incidents')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function createInterventionPlan(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $keyHash = $this->hash($input['plan_key']);
            $existing = DB::table('wellbeing_intervention_plans')
                ->where('tenant_id', $this->tenantContext->tenantId())
                ->where('plan_key_hash', $keyHash)
                ->first();
            if ($existing) {
                if (! hash_equals($existing->objective_checksum, $input['objective_checksum'])) {
                    throw ValidationException::withMessages(['plan_key' => 'Intervention-plan replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            if (Carbon::parse($input['expires_at'])->isPast()) {
                throw ValidationException::withMessages(['expires_at' => 'Intervention approval evidence must not already be expired.']);
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_intervention_plans')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'plan_key_hash' => $keyHash,
                'student_reference_hash' => $this->hash($input['student_reference']),
                'source_type' => $input['source_type'],
                'source_id' => $input['source_id'],
                'objective_checksum' => $input['objective_checksum'],
                'owner_reference_hash' => $this->hash($input['owner_reference']),
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'pending_approval',
                'starts_on' => $input['starts_on'],
                'ends_on' => $input['ends_on'],
                'expires_at' => $input['expires_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.intervention.staged', 'intervention_plan', $id, $input['objective_checksum']);

            return ['data' => DB::table('wellbeing_intervention_plans')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function approveInterventionPlan(User $actor, string $planId, array $input): object
    {
        Gate::forUser($actor)->authorize('wellbeing.approve');
        $plan = DB::table('wellbeing_intervention_plans')->where('id', $planId)->lockForUpdate()->firstOrFail();
        $actorHash = $this->actorHash($actor);
        if ($plan->status !== 'pending_approval'
            || Carbon::parse($plan->expires_at)->isPast()
            || hash_equals($plan->requested_by_hash, $actorHash)
            || ! hash_equals($plan->objective_checksum, $input['objective_checksum'])) {
            throw ValidationException::withMessages([
                'plan' => 'Intervention approval requires unexpired evidence and a different authorized actor.',
            ]);
        }

        DB::table('wellbeing_intervention_plans')->where('id', $planId)->update([
            'approved_by_hash' => $actorHash,
            'status' => 'active',
            'updated_at' => now(),
        ]);
        $this->receipt($actor, 'wellbeing.intervention.approved', 'intervention_plan', $planId, $input['approval_evidence_checksum']);

        return DB::table('wellbeing_intervention_plans')->where('id', $planId)->first();
    }

    public function reviewInterventionPlan(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.manage');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = DB::table('wellbeing_intervention_plans')->where('id', $planId)->where('status', 'active')->firstOrFail();
            $expectedSequence = (int) DB::table('wellbeing_intervention_reviews')->where('plan_id', $planId)->max('sequence') + 1;
            if ($input['sequence'] !== $expectedSequence) {
                throw ValidationException::withMessages([
                    'sequence' => 'Intervention reviews must be strictly monotonic.',
                ]);
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_intervention_reviews')->insert([
                'id' => $id,
                'tenant_id' => $this->tenantContext->tenantId(),
                'plan_id' => $plan->id,
                'sequence' => $input['sequence'],
                'outcome_code' => $input['outcome_code'],
                'reviewed_by_hash' => $this->actorHash($actor),
                'evidence_checksum' => $input['evidence_checksum'],
                'occurred_at' => $input['occurred_at'],
                'next_review_at' => $input['next_review_at'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($input['outcome_code'] === 'completed') {
                DB::table('wellbeing_intervention_plans')->where('id', $planId)->update(['status' => 'completed', 'updated_at' => now()]);
            }
            $this->receipt($actor, 'wellbeing.intervention.reviewed', 'intervention_review', $id, $input['evidence_checksum']);

            return ['data' => DB::table('wellbeing_intervention_reviews')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordDisclosure(User $actor, array $input): object
    {
        Gate::forUser($actor)->authorize('wellbeing.disclose');
        $expiresAt = Carbon::parse($input['expires_at']);
        if ($expiresAt->isPast() || $expiresAt->greaterThan(now()->addDay())) {
            throw ValidationException::withMessages([
                'expires_at' => 'Disclosure receipts must be purpose-limited and expire within 24 hours.',
            ]);
        }

        $id = (string) Str::uuid7();
        DB::table('wellbeing_disclosure_receipts')->insert([
            'id' => $id,
            'tenant_id' => $this->tenantContext->tenantId(),
            'aggregate_type' => $input['aggregate_type'],
            'aggregate_id' => $input['aggregate_id'],
            'purpose_code' => $input['purpose_code'],
            'recipient_role_code' => $input['recipient_role_code'],
            'actor_hash' => $this->actorHash($actor),
            'fields_checksum' => $input['fields_checksum'],
            'policy_checksum' => $input['policy_checksum'],
            'expires_at' => $expiresAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->receipt($actor, 'wellbeing.disclosure.recorded', 'wellbeing_disclosure', $id, $input['fields_checksum']);

        return DB::table('wellbeing_disclosure_receipts')->where('id', $id)->first();
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('wellbeing.reconcile');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $counts = [
                'medical_profile_count' => DB::table('wellbeing_medical_profiles')->where('tenant_id', $tenantId)->count(),
                'consent_count' => DB::table('wellbeing_consent_receipts')->where('tenant_id', $tenantId)->count(),
                'clinic_encounter_count' => DB::table('wellbeing_clinic_encounters')->where('tenant_id', $tenantId)->count(),
                'safeguarding_case_count' => DB::table('wellbeing_safeguarding_cases')->where('tenant_id', $tenantId)->count(),
                'behaviour_incident_count' => DB::table('wellbeing_behaviour_incidents')->where('tenant_id', $tenantId)->count(),
                'intervention_plan_count' => DB::table('wellbeing_intervention_plans')->where('tenant_id', $tenantId)->count(),
            ];
            if (collect($counts)->contains(fn (int $value, string $key): bool => $value !== $input[$key])
                || $input['control_count'] !== 19
                || $input['passed_control_count'] !== 19
                || $input['blocking_item_count'] !== 0) {
                throw ValidationException::withMessages([
                    'reconciliation' => 'Wellbeing reconciliation requires exact control totals and zero blockers.',
                ]);
            }

            $keyHash = $this->hash($input['reconciliation_key']);
            $existing = DB::table('wellbeing_reconciliations')
                ->where('tenant_id', $tenantId)
                ->where('reconciliation_key_hash', $keyHash)
                ->first();
            if ($existing) {
                if (! hash_equals($existing->snapshot_checksum, $input['snapshot_checksum'])) {
                    throw ValidationException::withMessages(['reconciliation_key' => 'Wellbeing reconciliation replay has conflicting evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            DB::table('wellbeing_reconciliations')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'reconciliation_key_hash' => $keyHash,
                'snapshot_checksum' => $input['snapshot_checksum'],
                ...$counts,
                'control_count' => 19,
                'passed_control_count' => 19,
                'blocking_item_count' => 0,
                'verified_by_hash' => $this->actorHash($actor),
                'verified_at' => $input['verified_at'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'wellbeing.reconciliation.recorded', 'wellbeing_reconciliation', $id, $input['snapshot_checksum']);

            return ['data' => DB::table('wellbeing_reconciliations')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    private function receipt(User $actor, string $eventCode, string $aggregateType, string $aggregateId, string $checksum): void
    {
        DB::table('wellbeing_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenantContext->tenantId(),
            'event_code' => $eventCode,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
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
