<?php

namespace App\Domain\Career;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class GovernedCareerAlumniOperations
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function catalog(User $actor, array $filters): object
    {
        Gate::forUser($actor)->authorize('career.read');
        $query = DB::table('career_opportunities')
            ->where('tenant_id', $this->tenantContext->tenantId())
            ->orderByDesc('opens_at');
        foreach (['opportunity_type', 'status'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }

        return $query->paginate((int) ($filters['per_page'] ?? 25));
    }

    public function stagePolicy(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.manage');

        return DB::transaction(function () use ($actor, $input): array {
            $tenantId = $this->tenantContext->tenantId();
            $keyHash = $this->hash($input['policy_key']);
            $existing = DB::table('career_policy_versions')->where('tenant_id', $tenantId)
                ->where('policy_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->portfolio_rules_checksum, $input['portfolio_rules_checksum'])) {
                    throw ValidationException::withMessages(['policy_key' => 'Career policy replay conflicts with governed evidence.']);
                }

                return ['data' => $existing, 'replayed' => true];
            }
            $latest = (int) DB::table('career_policy_versions')->where('tenant_id', $tenantId)->max('version');
            if ($input['version'] !== $latest + 1) {
                throw ValidationException::withMessages(['version' => 'Career policy versions must advance monotonically without gaps.']);
            }

            return $this->insert($actor, 'career_policy_versions', [
                'version' => $input['version'],
                'policy_key_hash' => $keyHash,
                'portfolio_rules_checksum' => $input['portfolio_rules_checksum'],
                'opportunity_rules_checksum' => $input['opportunity_rules_checksum'],
                'alumni_rules_checksum' => $input['alumni_rules_checksum'],
                'publication_expiry_days' => $input['publication_expiry_days'],
                'requested_by_hash' => $this->actorHash($actor),
                'status' => 'pending_approval',
                'effective_at' => $input['effective_at'] ?? null,
            ], 'career.policy.staged', 'career_policy', $input['portfolio_rules_checksum']);
        }, attempts: 3);
    }

    public function approvePolicy(User $actor, string $policyId, array $input): object
    {
        Gate::forUser($actor)->authorize('career.approve');

        return DB::transaction(function () use ($actor, $policyId, $input): object {
            $policy = DB::table('career_policy_versions')->where('id', $policyId)->lockForUpdate()->firstOrFail();
            $actorHash = $this->actorHash($actor);
            if ($policy->status !== 'pending_approval' || hash_equals($policy->requested_by_hash, $actorHash)
                || ! hash_equals($policy->portfolio_rules_checksum, $input['portfolio_rules_checksum'])
                || ! hash_equals($policy->opportunity_rules_checksum, $input['opportunity_rules_checksum'])
                || ! hash_equals($policy->alumni_rules_checksum, $input['alumni_rules_checksum'])) {
                throw ValidationException::withMessages(['policy' => 'Career policy approval requires exact evidence and a different authorized actor.']);
            }
            DB::table('career_policy_versions')->where('tenant_id', $this->tenantContext->tenantId())
                ->where('status', 'published')->update(['status' => 'superseded', 'updated_at' => now()]);
            DB::table('career_policy_versions')->where('id', $policyId)->update([
                'approved_by_hash' => $actorHash, 'status' => 'published', 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'career.policy.published', 'career_policy', $policyId, $input['approval_evidence_checksum']);

            return DB::table('career_policy_versions')->where('id', $policyId)->first();
        }, attempts: 3);
    }

    public function createPortfolio(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.portfolio');

        return $this->idempotentInsert($actor, 'learner_portfolios', 'portfolio_key_hash', $input['portfolio_key'], [
            'learner_reference_hash' => $this->hash($input['learner_reference']),
            'version' => $input['version'],
            'headline_checksum' => $input['headline_checksum'],
            'skills_checksum' => $input['skills_checksum'],
            'visibility' => 'private',
            'owner_hash' => $this->actorHash($actor),
            'status' => 'draft',
        ], 'career.portfolio.created', 'learner_portfolio', $input['skills_checksum']);
    }

    public function addEvidence(User $actor, string $portfolioId, array $input): array
    {
        Gate::forUser($actor)->authorize('career.portfolio');
        $portfolio = DB::table('learner_portfolios')->where('id', $portfolioId)->lockForUpdate()->firstOrFail();
        if ($portfolio->status === 'revoked') {
            throw ValidationException::withMessages(['portfolio' => 'Revoked portfolios cannot accept new evidence.']);
        }

        return $this->idempotentInsert($actor, 'portfolio_evidence_items', 'evidence_key_hash', $input['evidence_key'], [
            'portfolio_id' => $portfolioId,
            'evidence_type' => $input['evidence_type'],
            'source_reference_hash' => $this->hash($input['source_reference']),
            'artifact_checksum' => $input['artifact_checksum'],
            'verification_status' => 'verified',
            'verified_by_hash' => $this->actorHash($actor),
            'verified_at' => $input['verified_at'],
        ], 'career.portfolio.evidence_verified', 'portfolio_evidence', $input['artifact_checksum']);
    }

    public function publishPortfolio(User $actor, string $portfolioId, array $input): array
    {
        Gate::forUser($actor)->authorize('career.publish');

        return DB::transaction(function () use ($actor, $portfolioId, $input): array {
            $portfolio = DB::table('learner_portfolios')->where('id', $portfolioId)->lockForUpdate()->firstOrFail();
            $verified = DB::table('portfolio_evidence_items')->where('portfolio_id', $portfolioId)
                ->where('verification_status', 'verified')->count();
            if ($verified < 1 || $portfolio->owner_hash === $this->actorHash($actor)) {
                throw ValidationException::withMessages(['portfolio' => 'Portfolio publication requires verified evidence and a separate authorized approver.']);
            }
            $receipt = $this->idempotentInsert($actor, 'portfolio_publication_receipts', 'publication_key_hash', $input['publication_key'], [
                'portfolio_id' => $portfolioId,
                'audience_code' => $input['audience_code'],
                'field_set_checksum' => $input['field_set_checksum'],
                'consent_checksum' => $input['consent_checksum'],
                'approved_by_hash' => $this->actorHash($actor),
                'published_at' => $input['published_at'],
                'expires_at' => $input['expires_at'],
            ], 'career.portfolio.published', 'portfolio_publication', $input['field_set_checksum']);
            DB::table('learner_portfolios')->where('id', $portfolioId)->update([
                'visibility' => $input['audience_code'], 'status' => 'published', 'updated_at' => now(),
            ]);

            return $receipt;
        }, attempts: 3);
    }

    public function createOpportunity(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.opportunity');

        return $this->idempotentInsert($actor, 'career_opportunities', 'opportunity_key_hash', $input['opportunity_key'], [
            'provider_reference_hash' => $this->hash($input['provider_reference']),
            'opportunity_type' => $input['opportunity_type'],
            'title_checksum' => $input['title_checksum'],
            'criteria_checksum' => $input['criteria_checksum'],
            'fairness_review_checksum' => $input['fairness_review_checksum'],
            'requested_by_hash' => $this->actorHash($actor),
            'status' => 'pending_approval',
            'opens_at' => $input['opens_at'],
            'closes_at' => $input['closes_at'],
        ], 'career.opportunity.staged', 'career_opportunity', $input['criteria_checksum']);
    }

    public function approveOpportunity(User $actor, string $opportunityId, array $input): object
    {
        Gate::forUser($actor)->authorize('career.approve');

        return DB::transaction(function () use ($actor, $opportunityId, $input): object {
            $opportunity = DB::table('career_opportunities')->where('id', $opportunityId)->lockForUpdate()->firstOrFail();
            if ($opportunity->status !== 'pending_approval' || hash_equals($opportunity->requested_by_hash, $this->actorHash($actor))
                || ! hash_equals($opportunity->criteria_checksum, $input['criteria_checksum'])
                || ! hash_equals($opportunity->fairness_review_checksum, $input['fairness_review_checksum'])) {
                throw ValidationException::withMessages(['opportunity' => 'Opportunity approval requires exact fairness evidence and a different authorized actor.']);
            }
            DB::table('career_opportunities')->where('id', $opportunityId)->update([
                'approved_by_hash' => $this->actorHash($actor), 'status' => 'published', 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'career.opportunity.published', 'career_opportunity', $opportunityId, $input['approval_evidence_checksum']);

            return DB::table('career_opportunities')->where('id', $opportunityId)->first();
        }, attempts: 3);
    }

    public function submitApplication(User $actor, string $opportunityId, array $input): array
    {
        Gate::forUser($actor)->authorize('career.apply');
        $opportunity = DB::table('career_opportunities')->where('id', $opportunityId)->lockForUpdate()->firstOrFail();
        $portfolio = DB::table('learner_portfolios')->where('id', $input['portfolio_id'])->lockForUpdate()->firstOrFail();
        if ($opportunity->status !== 'published' || now()->lt($opportunity->opens_at) || now()->gt($opportunity->closes_at)
            || $portfolio->status !== 'published') {
            throw ValidationException::withMessages(['application' => 'Application requires an open approved opportunity and a published portfolio.']);
        }

        return $this->idempotentInsert($actor, 'career_applications', 'application_key_hash', $input['application_key'], [
            'opportunity_id' => $opportunityId,
            'learner_reference_hash' => $this->hash($input['learner_reference']),
            'portfolio_id' => $input['portfolio_id'],
            'consent_checksum' => $input['consent_checksum'],
            'submission_checksum' => $input['submission_checksum'],
            'state' => 'submitted',
            'submitted_at' => $input['submitted_at'],
        ], 'career.application.submitted', 'career_application', $input['submission_checksum']);
    }

    public function transitionApplication(User $actor, string $applicationId, array $input): object
    {
        Gate::forUser($actor)->authorize('career.review');

        return DB::transaction(function () use ($actor, $applicationId, $input): object {
            $application = DB::table('career_applications')->where('id', $applicationId)->lockForUpdate()->firstOrFail();
            $latest = (int) DB::table('career_application_events')->where('application_id', $applicationId)->max('sequence');
            if ($input['sequence'] !== $latest + 1) {
                throw ValidationException::withMessages(['sequence' => 'Career application events must be strictly monotonic.']);
            }
            DB::table('career_application_events')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenantContext->tenantId(),
                'application_id' => $applicationId, 'sequence' => $input['sequence'],
                'transition_code' => $input['transition_code'], 'actor_hash' => $this->actorHash($actor),
                'decision_checksum' => $input['decision_checksum'], 'occurred_at' => $input['occurred_at'],
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('career_applications')->where('id', $applicationId)->update([
                'state' => $input['transition_code'], 'updated_at' => now(),
            ]);
            $this->receipt($actor, 'career.application.transitioned', 'career_application', $applicationId, $input['decision_checksum']);

            return DB::table('career_applications')->where('id', $applicationId)->first();
        }, attempts: 3);
    }

    public function verifyPlacement(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.placement');
        $application = DB::table('career_applications')->where('id', $input['application_id'])->lockForUpdate()->firstOrFail();
        if (! in_array($application->state, ['selected', 'offered', 'accepted'], true)) {
            throw ValidationException::withMessages(['application_id' => 'Placement verification requires a selected or accepted application.']);
        }

        return $this->idempotentInsert($actor, 'career_placements', 'placement_key_hash', $input['placement_key'], [
            'application_id' => $input['application_id'],
            'provider_reference_hash' => $this->hash($input['provider_reference']),
            'outcome_code' => $input['outcome_code'],
            'evidence_checksum' => $input['evidence_checksum'],
            'verified_by_hash' => $this->actorHash($actor),
            'starts_at' => $input['starts_at'],
            'ends_at' => $input['ends_at'] ?? null,
        ], 'career.placement.verified', 'career_placement', $input['evidence_checksum']);
    }

    public function transitionAlumni(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.alumni');
        if (! $input['graduation_confirmed']) {
            throw ValidationException::withMessages(['graduation_confirmed' => 'Alumni transition requires final graduation evidence.']);
        }

        return $this->idempotentInsert($actor, 'alumni_profiles', 'transition_key_hash', $input['transition_key'], [
            'learner_reference_hash' => $this->hash($input['learner_reference']),
            'alumni_reference_hash' => $this->hash($input['alumni_reference']),
            'graduation_evidence_checksum' => $input['graduation_evidence_checksum'],
            'contact_consent_checksum' => $input['contact_consent_checksum'],
            'status' => 'active',
            'transitioned_at' => $input['transitioned_at'],
            'consent_expires_at' => $input['consent_expires_at'],
        ], 'career.alumni.transitioned', 'alumni_profile', $input['graduation_evidence_checksum']);
    }

    public function createMentorship(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.mentor');
        $alumni = DB::table('alumni_profiles')->where('id', $input['alumni_profile_id'])->lockForUpdate()->firstOrFail();
        if ($alumni->status !== 'active' || now()->gte($alumni->consent_expires_at)) {
            throw ValidationException::withMessages(['alumni_profile_id' => 'Mentorship requires active alumni consent and safeguarding evidence.']);
        }

        return $this->idempotentInsert($actor, 'alumni_mentorship_matches', 'match_key_hash', $input['match_key'], [
            'alumni_profile_id' => $input['alumni_profile_id'],
            'learner_reference_hash' => $this->hash($input['learner_reference']),
            'purpose_code' => $input['purpose_code'],
            'safeguarding_checksum' => $input['safeguarding_checksum'],
            'consent_checksum' => $input['consent_checksum'],
            'approved_by_hash' => $this->actorHash($actor),
            'status' => 'active',
            'starts_at' => $input['starts_at'],
            'expires_at' => $input['expires_at'],
        ], 'career.mentorship.approved', 'alumni_mentorship', $input['safeguarding_checksum']);
    }

    public function recordEngagement(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.alumni');

        return $this->idempotentInsert($actor, 'alumni_engagements', 'engagement_key_hash', $input['engagement_key'], [
            'alumni_profile_id' => $input['alumni_profile_id'],
            'engagement_type' => $input['engagement_type'],
            'purpose_checksum' => $input['purpose_checksum'],
            'consent_checksum' => $input['consent_checksum'],
            'outcome_checksum' => $input['outcome_checksum'] ?? null,
            'scheduled_at' => $input['scheduled_at'],
            'completed_at' => $input['completed_at'] ?? null,
        ], 'career.alumni.engagement_recorded', 'alumni_engagement', $input['purpose_checksum']);
    }

    public function reconcile(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('career.reconcile');
        if ($input['control_count'] !== 22 || $input['passed_control_count'] !== 22 || $input['blocking_item_count'] !== 0) {
            throw ValidationException::withMessages(['controls' => 'Career and alumni reconciliation requires exact control totals and zero blockers.']);
        }

        return $this->idempotentInsert($actor, 'career_reconciliations', 'reconciliation_key_hash', $input['reconciliation_key'], [
            'snapshot_checksum' => $input['snapshot_checksum'],
            'portfolio_count' => $input['portfolio_count'],
            'evidence_item_count' => $input['evidence_item_count'],
            'publication_count' => $input['publication_count'],
            'opportunity_count' => $input['opportunity_count'],
            'application_count' => $input['application_count'],
            'placement_count' => $input['placement_count'],
            'alumni_count' => $input['alumni_count'],
            'mentorship_count' => $input['mentorship_count'],
            'engagement_count' => $input['engagement_count'],
            'control_count' => 22, 'passed_control_count' => 22, 'blocking_item_count' => 0,
            'verified_by_hash' => $this->actorHash($actor), 'verified_at' => $input['verified_at'],
        ], 'career.reconciliation.recorded', 'career_reconciliation', $input['snapshot_checksum']);
    }

    private function idempotentInsert(User $actor, string $table, string $keyColumn, string $key, array $values, string $event, string $type, string $checksum): array
    {
        return DB::transaction(function () use ($actor, $table, $keyColumn, $key, $values, $event, $type, $checksum): array {
            $keyHash = $this->hash($key);
            $existing = DB::table($table)->where('tenant_id', $this->tenantContext->tenantId())
                ->where($keyColumn, $keyHash)->lockForUpdate()->first();
            if ($existing) {
                return ['data' => $existing, 'replayed' => true];
            }

            return $this->insert($actor, $table, array_merge([$keyColumn => $keyHash], $values), $event, $type, $checksum);
        }, attempts: 3);
    }

    private function insert(User $actor, string $table, array $values, string $event, string $type, string $checksum): array
    {
        $id = (string) Str::uuid7();
        DB::table($table)->insert(array_merge([
            'id' => $id, 'tenant_id' => $this->tenantContext->tenantId(),
            'created_at' => now(), 'updated_at' => now(),
        ], $values));
        $this->receipt($actor, $event, $type, $id, $checksum);

        return ['data' => DB::table($table)->where('id', $id)->first(), 'replayed' => false];
    }

    private function receipt(User $actor, string $event, string $type, string $id, string $checksum): void
    {
        DB::table('career_audit_receipts')->insert([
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
