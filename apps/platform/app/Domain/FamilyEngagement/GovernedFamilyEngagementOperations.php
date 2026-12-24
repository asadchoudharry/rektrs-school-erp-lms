<?php

namespace App\Domain\FamilyEngagement;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedFamilyEngagementOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('family_engagement.read');

        $query = DB::table('family_engagement_requests')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderBy('sla_due_at');
        foreach (['status', 'request_type', 'priority'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function stagePolicy(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['policy_key']);
            $existing = DB::table('family_engagement_policy_versions')
                ->where('tenant_id', $tenantId)->where('policy_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->authority_rules_checksum, $input['authority_rules_checksum'])
                    || ! hash_equals($existing->resolution_rules_checksum, $input['resolution_rules_checksum'])) {
                    throw ValidationException::withMessages(['policy_key' => 'Family-engagement policy replay conflicts with governed evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $latest = (int) DB::table('family_engagement_policy_versions')->where('tenant_id', $tenantId)->max('version');
            if ($input['version'] !== $latest + 1) {
                throw ValidationException::withMessages(['version' => 'Family-engagement policy versions must advance monotonically without gaps.']);
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_policy_versions')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'policy_key_hash' => $keyHash,
                'version' => $input['version'], 'request_sla_hours' => $input['request_sla_hours'],
                'complaint_sla_hours' => $input['complaint_sla_hours'], 'appeal_window_days' => $input['appeal_window_days'],
                'authority_rules_checksum' => $input['authority_rules_checksum'],
                'consent_rules_checksum' => $input['consent_rules_checksum'],
                'resolution_rules_checksum' => $input['resolution_rules_checksum'],
                'requested_by_hash' => $this->actorHash($actor), 'status' => 'pending_approval',
                'effective_at' => $input['effective_at'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.policy.staged', 'family_policy', $id, $input['authority_rules_checksum']);

            return ['data' => DB::table('family_engagement_policy_versions')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function approvePolicy(User $actor, string $policyId, array $input): object
    {
        Gate::forUser($actor)->authorize('family_engagement.approve');

        return DB::transaction(function () use ($actor, $policyId, $input): object {
            $policy = DB::table('family_engagement_policy_versions')->where('id', $policyId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($policy->status !== 'pending_approval' || hash_equals($policy->requested_by_hash, $actorHash)
                || ! hash_equals($policy->authority_rules_checksum, $input['authority_rules_checksum'])
                || ! hash_equals($policy->consent_rules_checksum, $input['consent_rules_checksum'])
                || ! hash_equals($policy->resolution_rules_checksum, $input['resolution_rules_checksum'])) {
                throw ValidationException::withMessages(['policy' => 'Family-engagement policy approval requires exact evidence and a different authorized actor.']);
            }
            DB::table('family_engagement_policy_versions')->where('tenant_id', $this->tenantContext->tenantId())
                ->where('status', 'published')->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('family_engagement_policy_versions')->where('id', $policyId)->update([
                'approved_by_hash' => $actorHash, 'status' => 'published', 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.policy.published', 'family_policy', $policyId, $input['approval_evidence_checksum']);

            return DB::table('family_engagement_policy_versions')->where('id', $policyId)->first();
        }, attempts: 3);
    }

    public function recordGuardianAuthority(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.authority');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['authority_key']);
            $existing = DB::table('family_engagement_guardian_authorities')
                ->where('tenant_id', $tenantId)->where('authority_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->authority_evidence_checksum, $input['authority_evidence_checksum'])) {
                    throw ValidationException::withMessages(['authority_key' => 'Guardian-authority replay conflicts with verified evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            if (Carbon::parse($input['expires_at'])->lessThanOrEqualTo(Carbon::parse($input['verified_at']))) {
                throw ValidationException::withMessages(['expires_at' => 'Guardian authority must remain valid after verification.']);
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_guardian_authorities')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'campus_id' => $input['campus_id'] ?? null,
                'authority_key_hash' => $keyHash, 'guardian_reference_hash' => $this->hash($input['guardian_reference']),
                'student_reference_hash' => $this->hash($input['student_reference']), 'allowed_purposes' => json_encode($input['allowed_purposes']),
                'relationship_code' => $input['relationship_code'], 'identity_evidence_checksum' => $input['identity_evidence_checksum'],
                'authority_evidence_checksum' => $input['authority_evidence_checksum'], 'status' => 'active',
                'verified_at' => $input['verified_at'], 'expires_at' => $input['expires_at'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.guardian_authority.verified', 'guardian_authority', $id, $input['authority_evidence_checksum']);

            return ['data' => DB::table('family_engagement_guardian_authorities')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function submitRequest(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.request');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['request_key']);
            $existing = DB::table('family_engagement_requests')
                ->where('tenant_id', $tenantId)->where('request_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->summary_checksum, $input['summary_checksum'])) {
                    throw ValidationException::withMessages(['request_key' => 'Family request replay conflicts with the original evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $authority = $this->activeAuthority($input['authority_id'], $input['student_reference'], 'submit_request');
            $policy = $this->publishedPolicy();
            $submittedAt = Carbon::parse($input['submitted_at']);
            $id = (string) Str::uuid7();
            DB::table('family_engagement_requests')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'campus_id' => $input['campus_id'] ?? null,
                'request_key_hash' => $keyHash, 'authority_id' => $authority->id,
                'student_reference_hash' => $this->hash($input['student_reference']), 'request_type' => $input['request_type'],
                'summary_checksum' => $input['summary_checksum'], 'routing_code' => $input['routing_code'],
                'priority' => $input['priority'], 'status' => 'submitted', 'submitted_at' => $submittedAt,
                'sla_due_at' => $submittedAt->copy()->addHours((int) $policy->request_sla_hours),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('family_engagement_request_events')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'request_id' => $id, 'sequence' => 1,
                'transition_code' => 'submitted', 'actor_hash' => $this->actorHash($actor),
                'evidence_checksum' => $input['summary_checksum'], 'occurred_at' => $submittedAt,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.request.submitted', 'family_request', $id, $input['summary_checksum']);

            return ['data' => DB::table('family_engagement_requests')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function transitionRequest(User $actor, string $requestId, array $input): object
    {
        Gate::forUser($actor)->authorize('family_engagement.resolve');

        return DB::transaction(function () use ($actor, $requestId, $input): object {
            $request = DB::table('family_engagement_requests')->where('id', $requestId)->lockForUpdate()->firstOrFail();
            $lastEvent = DB::table('family_engagement_request_events')->where('request_id', $requestId)
                ->orderByDesc('sequence')->lockForUpdate()->first();
            if ($input['sequence'] !== ((int) $lastEvent->sequence + 1)) {
                throw ValidationException::withMessages(['sequence' => 'Family-request events must be strictly monotonic.']);
            }
            $allowed = ['submitted' => ['triaged'], 'triaged' => ['in_progress', 'waiting_family'], 'waiting_family' => ['in_progress'], 'in_progress' => ['resolved', 'rejected'], 'resolved' => [], 'rejected' => []];
            if (! in_array($input['transition_code'], $allowed[$request->status] ?? [], true)) {
                throw ValidationException::withMessages(['transition_code' => 'Family-request transition is invalid for the current state.']);
            }
            DB::table('family_engagement_request_events')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenantContext->tenantId(), 'request_id' => $requestId,
                'sequence' => $input['sequence'], 'transition_code' => $input['transition_code'],
                'actor_hash' => $this->actorHash($actor), 'evidence_checksum' => $input['evidence_checksum'],
                'occurred_at' => $input['occurred_at'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('family_engagement_requests')->where('id', $requestId)->update([
                'owner_reference_hash' => $input['owner_reference'] ? $this->hash($input['owner_reference']) : $request->owner_reference_hash,
                'status' => $input['transition_code'],
                'closed_at' => in_array($input['transition_code'], ['resolved', 'rejected'], true) ? $input['occurred_at'] : null,
                'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.request.transitioned', 'family_request', $requestId, $input['evidence_checksum']);

            return DB::table('family_engagement_requests')->where('id', $requestId)->first();
        }, attempts: 3);
    }

    public function scheduleAppointment(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.appointment');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['appointment_key']);
            $existing = DB::table('family_engagement_appointments')->where('tenant_id', $tenantId)
                ->where('appointment_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $this->activeAuthority($input['authority_id'], $input['student_reference'], 'book_appointment');
            $startsAt = Carbon::parse($input['starts_at']);
            $endsAt = Carbon::parse($input['ends_at']);
            if ($endsAt->lessThanOrEqualTo($startsAt) || $endsAt->diffInMinutes($startsAt) > 120) {
                throw ValidationException::withMessages(['ends_at' => 'Family appointments must be positive and no longer than 120 minutes.']);
            }
            $staffHash = $this->hash($input['staff_reference']);
            $overlap = DB::table('family_engagement_appointments')->where('tenant_id', $tenantId)
                ->where('staff_reference_hash', $staffHash)->whereNotIn('status', ['cancelled', 'declined'])
                ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)->lockForUpdate()->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['starts_at' => 'Family appointment overlaps an active staff slot.']);
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_appointments')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'campus_id' => $input['campus_id'] ?? null,
                'appointment_key_hash' => $keyHash, 'authority_id' => $input['authority_id'],
                'student_reference_hash' => $this->hash($input['student_reference']), 'staff_reference_hash' => $staffHash,
                'purpose_code' => $input['purpose_code'], 'channel' => $input['channel'], 'timezone' => $input['timezone'],
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => 'offered',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.appointment.offered', 'family_appointment', $id, $input['slot_checksum']);

            return ['data' => DB::table('family_engagement_appointments')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function confirmAppointment(User $actor, string $appointmentId, array $input): object
    {
        Gate::forUser($actor)->authorize('family_engagement.appointment');

        return DB::transaction(function () use ($actor, $appointmentId, $input): object {
            $appointment = DB::table('family_engagement_appointments')->where('id', $appointmentId)->lockForUpdate()->firstOrFail();
            if ($appointment->status !== 'offered' || Carbon::parse($appointment->starts_at)->isPast()) {
                throw ValidationException::withMessages(['appointment' => 'Only an unexpired offered appointment can be confirmed.']);
            }
            DB::table('family_engagement_appointments')->where('id', $appointmentId)->update([
                'status' => $input['decision'], 'confirmation_checksum' => $input['confirmation_checksum'],
                'confirmed_at' => $input['confirmed_at'], 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.appointment.confirmed', 'family_appointment', $appointmentId, $input['confirmation_checksum']);

            return DB::table('family_engagement_appointments')->where('id', $appointmentId)->first();
        }, attempts: 3);
    }

    public function createConsentCampaign(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.consent');
        $keyHash = $this->hash($input['campaign_key']);

        return DB::transaction(function () use ($actor, $input, $keyHash): array {
            $tenantId = $this->tenantContext->tenantId();
            $existing = DB::table('family_engagement_consent_campaigns')->where('tenant_id', $tenantId)
                ->where('campaign_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $latest = (int) DB::table('family_engagement_consent_campaigns')->where('tenant_id', $tenantId)
                ->where('purpose_code', $input['purpose_code'])->max('version');
            if ($input['version'] !== $latest + 1 || Carbon::parse($input['closes_at'])->lessThanOrEqualTo(Carbon::parse($input['opens_at']))) {
                throw ValidationException::withMessages(['version' => 'Consent campaign versions and decision window must be valid and monotonic.']);
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_consent_campaigns')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'campaign_key_hash' => $keyHash,
                'purpose_code' => $input['purpose_code'], 'version' => $input['version'],
                'audience_checksum' => $input['audience_checksum'], 'notice_checksum' => $input['notice_checksum'],
                'requested_by_hash' => $this->actorHash($actor), 'approved_by_hash' => $input['approved_by_hash'],
                'status' => 'published', 'opens_at' => $input['opens_at'], 'closes_at' => $input['closes_at'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if (hash_equals($this->actorHash($actor), $input['approved_by_hash'])) {
                throw ValidationException::withMessages(['approved_by_hash' => 'Consent campaign publication requires a different authorized approver.']);
            }
            $this->receipt($actor, 'family.consent_campaign.published', 'consent_campaign', $id, $input['notice_checksum']);

            return ['data' => DB::table('family_engagement_consent_campaigns')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordConsentDecision(User $actor, string $campaignId, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.consent');

        return DB::transaction(function () use ($actor, $campaignId, $input): array {
            $campaign = DB::table('family_engagement_consent_campaigns')->where('id', $campaignId)->lockForUpdate()->firstOrFail();
            $this->activeAuthority($input['authority_id'], $input['student_reference'], 'decide_consent');
            if ($campaign->status !== 'published' || ! hash_equals($campaign->notice_checksum, $input['notice_checksum'])) {
                throw ValidationException::withMessages(['campaign' => 'Consent decision must bind the active published notice.']);
            }
            $existing = DB::table('family_engagement_consent_receipts')->where('campaign_id', $campaignId)
                ->where('authority_id', $input['authority_id'])->where('student_reference_hash', $this->hash($input['student_reference']))
                ->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_consent_receipts')->insert([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), 'campaign_id' => $campaignId,
                'authority_id' => $input['authority_id'], 'student_reference_hash' => $this->hash($input['student_reference']),
                'decision' => $input['decision'], 'notice_checksum' => $input['notice_checksum'],
                'decision_checksum' => $input['decision_checksum'], 'decided_at' => $input['decided_at'],
                'withdrawn_at' => $input['withdrawn_at'] ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.consent.decided', 'consent_receipt', $id, $input['decision_checksum']);

            return ['data' => DB::table('family_engagement_consent_receipts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function submitComplaint(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.complaint');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['complaint_key']);
            $existing = DB::table('family_engagement_complaints')->where('tenant_id', $tenantId)
                ->where('complaint_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $this->activeAuthority($input['authority_id'], $input['student_reference'], 'submit_complaint');
            $submittedBy = $this->actorHash($actor);
            $investigator = $this->hash($input['investigator_reference']);
            if (hash_equals($submittedBy, $investigator)) {
                throw ValidationException::withMessages(['investigator_reference' => 'Complaint investigation requires an independent authorized actor.']);
            }
            $submittedAt = Carbon::parse($input['submitted_at']);
            $policy = $this->publishedPolicy();
            $id = (string) Str::uuid7();
            DB::table('family_engagement_complaints')->insert([
                'id' => $id, 'tenant_id' => $tenantId, 'campus_id' => $input['campus_id'] ?? null,
                'complaint_key_hash' => $keyHash, 'authority_id' => $input['authority_id'],
                'student_reference_hash' => $this->hash($input['student_reference']),
                'category_code' => $input['category_code'], 'severity' => $input['severity'],
                'summary_checksum' => $input['summary_checksum'], 'submitted_by_hash' => $submittedBy,
                'investigator_hash' => $investigator, 'status' => 'under_review', 'submitted_at' => $submittedAt,
                'sla_due_at' => $submittedAt->copy()->addHours((int) $policy->complaint_sla_hours),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.complaint.submitted', 'family_complaint', $id, $input['summary_checksum']);

            return ['data' => DB::table('family_engagement_complaints')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function decideAppeal(User $actor, string $complaintId, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.appeal');

        return DB::transaction(function () use ($actor, $complaintId, $input): array {
            $complaint = DB::table('family_engagement_complaints')->where('id', $complaintId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($complaint->status !== 'decided' || ! $complaint->decided_at
                || hash_equals($complaint->investigator_hash, $actorHash)
                || Carbon::parse($input['requested_at'])->greaterThan(Carbon::parse($complaint->decided_at)->addDays((int) $this->publishedPolicy()->appeal_window_days))) {
                throw ValidationException::withMessages(['appeal' => 'Appeal requires a decided complaint, an independent reviewer and an open appeal window.']);
            }
            $keyHash = $this->hash($input['appeal_key']);
            $existing = DB::table('family_engagement_appeals')->where('tenant_id', $this->tenantContext->tenantId())
                ->where('appeal_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_appeals')->insert([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), 'complaint_id' => $complaintId,
                'appeal_key_hash' => $keyHash, 'grounds_checksum' => $input['grounds_checksum'],
                'requested_by_hash' => $this->hash($input['requested_by_reference']), 'reviewed_by_hash' => $actorHash,
                'decision' => $input['decision'], 'decision_checksum' => $input['decision_checksum'],
                'requested_at' => $input['requested_at'], 'decided_at' => $input['decided_at'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.appeal.decided', 'family_appeal', $id, $input['decision_checksum']);

            return ['data' => DB::table('family_engagement_appeals')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function recordResolution(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.resolve');

        return DB::transaction(function () use ($actor, $input): array {
            $table = $input['source_type'] === 'request' ? 'family_engagement_requests' : 'family_engagement_complaints';
            $source = DB::table($table)->where('id', $input['source_id'])->lockForUpdate()->firstOrFail();
            $terminal = $input['source_type'] === 'request' ? ['resolved', 'rejected'] : ['decided', 'closed'];
            if (! in_array($source->status, $terminal, true)
                || ($input['family_ack_status'] === 'acknowledged' && empty($input['ack_checksum']))) {
                throw ValidationException::withMessages(['source_id' => 'Resolution requires a terminal source and exact acknowledgement evidence.']);
            }
            $existing = DB::table('family_engagement_resolution_receipts')->where('source_type', $input['source_type'])
                ->where('source_id', $input['source_id'])->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_resolution_receipts')->insert([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), 'source_type' => $input['source_type'],
                'source_id' => $input['source_id'], 'resolution_code' => $input['resolution_code'],
                'resolution_checksum' => $input['resolution_checksum'], 'resolved_by_hash' => $this->actorHash($actor),
                'family_ack_status' => $input['family_ack_status'], 'ack_checksum' => $input['ack_checksum'] ?? null,
                'resolved_at' => $input['resolved_at'], 'acknowledged_at' => $input['acknowledged_at'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.resolution.recorded', 'family_resolution', $id, $input['resolution_checksum']);

            return ['data' => DB::table('family_engagement_resolution_receipts')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('family_engagement.reconcile');
        if ($input['control_count'] !== 20 || $input['passed_control_count'] !== 20 || $input['blocking_item_count'] !== 0) {
            throw ValidationException::withMessages(['controls' => 'Family-engagement reconciliation requires exact control totals and zero blockers.']);
        }
        $keyHash = $this->hash($input['reconciliation_key']);

        return DB::transaction(function () use ($actor, $input, $keyHash): array {
            $existing = DB::table('family_engagement_reconciliations')->where('tenant_id', $this->tenantContext->tenantId())
                ->where('reconciliation_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }
            $id = (string) Str::uuid7();
            DB::table('family_engagement_reconciliations')->insert([
                'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(), 'reconciliation_key_hash' => $keyHash,
                'snapshot_checksum' => $input['snapshot_checksum'], 'authority_count' => $input['authority_count'],
                'request_count' => $input['request_count'], 'appointment_count' => $input['appointment_count'],
                'campaign_count' => $input['campaign_count'], 'consent_receipt_count' => $input['consent_receipt_count'],
                'complaint_count' => $input['complaint_count'], 'appeal_count' => $input['appeal_count'],
                'resolution_count' => $input['resolution_count'], 'control_count' => 20, 'passed_control_count' => 20,
                'blocking_item_count' => 0, 'verified_by_hash' => $this->actorHash($actor),
                'verified_at' => $input['verified_at'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'family.reconciliation.recorded', 'family_reconciliation', $id, $input['snapshot_checksum']);

            return ['data' => DB::table('family_engagement_reconciliations')->where('id', $id)->first(), 'replayed' => false];
        }, attempts: 3);
    }

    private function activeAuthority(string $authorityId, string $studentReference, string $purpose): object
    {
        $authority = DB::table('family_engagement_guardian_authorities')->where('id', $authorityId)->lockForUpdate()->firstOrFail();
        $purposes = json_decode($authority->allowed_purposes, true) ?: [];
        if ($authority->status !== 'active' || Carbon::parse($authority->expires_at)->isPast()
            || ! hash_equals($authority->student_reference_hash, $this->hash($studentReference))
            || ! in_array($purpose, $purposes, true)) {
            throw ValidationException::withMessages(['authority_id' => 'Guardian authority must be active, child-scoped, purpose-scoped and unexpired.']);
        }

        return $authority;
    }

    private function publishedPolicy(): object
    {
        return DB::table('family_engagement_policy_versions')->where('tenant_id', $this->tenantContext->tenantId())
            ->where('status', 'published')->orderByDesc('version')->lockForUpdate()->firstOrFail();
    }

    private function receipt(User $actor, string $event, string $type, string $id, string $checksum): void
    {
        DB::table('family_engagement_audit_receipts')->insert([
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
