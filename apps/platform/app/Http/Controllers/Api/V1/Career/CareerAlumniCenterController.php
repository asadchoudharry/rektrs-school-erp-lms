<?php

namespace App\Http\Controllers\Api\V1\Career;

use App\Domain\Career\GovernedCareerAlumniOperations;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class CareerAlumniCenterController extends Controller
{
    public function catalog(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->catalog($request->user(), $request->validate([
            'opportunity_type' => ['nullable', Rule::in(['internship', 'job', 'scholarship', 'apprenticeship', 'volunteering'])],
            'status' => ['nullable', Rule::in(['pending_approval', 'published', 'closed', 'withdrawn'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]))]);
    }

    public function stagePolicy(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->stagePolicy($request->user(), $request->validate([
            'policy_key' => ['required', 'string', 'min:16', 'max:180'], 'version' => ['required', 'integer', 'min:1'],
            'portfolio_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'opportunity_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'alumni_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'publication_expiry_days' => ['required', 'integer', 'min:1', 'max:365'],
            'effective_at' => ['nullable', 'date', 'after:now'],
        ])));
    }

    public function approvePolicy(Request $request, string $policy, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approvePolicy($request->user(), $policy, $request->validate([
            'portfolio_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'opportunity_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'alumni_rules_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function portfolio(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->createPortfolio($request->user(), $request->validate([
            'portfolio_key' => ['required', 'string', 'min:16', 'max:180'],
            'learner_reference' => ['required', 'string', 'min:8', 'max:256'],
            'version' => ['required', 'integer', 'min:1'],
            'headline_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'skills_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ])));
    }

    public function evidence(Request $request, string $portfolio, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->addEvidence($request->user(), $portfolio, $request->validate([
            'evidence_key' => ['required', 'string', 'min:16', 'max:180'],
            'evidence_type' => ['required', Rule::in(['credential', 'project', 'assessment', 'award', 'service', 'employment'])],
            'source_reference' => ['required', 'string', 'min:8', 'max:256'],
            'artifact_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'verified_at' => ['required', 'date'],
        ])));
    }

    public function publication(Request $request, string $portfolio, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->publishPortfolio($request->user(), $portfolio, $request->validate([
            'publication_key' => ['required', 'string', 'min:16', 'max:180'],
            'audience_code' => ['required', Rule::in(['institution', 'verified_employers', 'public_link'])],
            'field_set_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'consent_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'published_at' => ['required', 'date'], 'expires_at' => ['required', 'date', 'after:published_at'],
        ])));
    }

    public function opportunity(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->createOpportunity($request->user(), $request->validate([
            'opportunity_key' => ['required', 'string', 'min:16', 'max:180'],
            'provider_reference' => ['required', 'string', 'min:8', 'max:256'],
            'opportunity_type' => ['required', Rule::in(['internship', 'job', 'scholarship', 'apprenticeship', 'volunteering'])],
            'title_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'criteria_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'fairness_review_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'opens_at' => ['required', 'date'], 'closes_at' => ['required', 'date', 'after:opens_at'],
        ])));
    }

    public function approveOpportunity(Request $request, string $opportunity, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->approveOpportunity($request->user(), $opportunity, $request->validate([
            'criteria_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'fairness_review_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]))]);
    }

    public function application(Request $request, string $opportunity, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->submitApplication($request->user(), $opportunity, $request->validate([
            'application_key' => ['required', 'string', 'min:16', 'max:180'],
            'learner_reference' => ['required', 'string', 'min:8', 'max:256'], 'portfolio_id' => ['required', 'uuid'],
            'consent_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'submission_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'submitted_at' => ['required', 'date'],
        ])));
    }

    public function transitionApplication(Request $request, string $application, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return response()->json(['data' => $operations->transitionApplication($request->user(), $application, $request->validate([
            'sequence' => ['required', 'integer', 'min:1'],
            'transition_code' => ['required', Rule::in(['screened', 'shortlisted', 'interviewed', 'selected', 'offered', 'accepted', 'declined', 'closed'])],
            'decision_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'occurred_at' => ['required', 'date'],
        ]))]);
    }

    public function placement(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->verifyPlacement($request->user(), $request->validate([
            'placement_key' => ['required', 'string', 'min:16', 'max:180'], 'application_id' => ['required', 'uuid'],
            'provider_reference' => ['required', 'string', 'min:8', 'max:256'],
            'outcome_code' => ['required', Rule::in(['internship_started', 'job_started', 'scholarship_awarded', 'apprenticeship_started', 'volunteering_started'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'], 'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
        ])));
    }

    public function alumniTransition(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->transitionAlumni($request->user(), $request->validate([
            'transition_key' => ['required', 'string', 'min:16', 'max:180'],
            'learner_reference' => ['required', 'string', 'min:8', 'max:256'],
            'alumni_reference' => ['required', 'string', 'min:8', 'max:256'],
            'graduation_confirmed' => ['required', 'boolean'],
            'graduation_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'contact_consent_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'transitioned_at' => ['required', 'date'], 'consent_expires_at' => ['required', 'date', 'after:transitioned_at'],
        ])));
    }

    public function mentorship(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->createMentorship($request->user(), $request->validate([
            'match_key' => ['required', 'string', 'min:16', 'max:180'], 'alumni_profile_id' => ['required', 'uuid'],
            'learner_reference' => ['required', 'string', 'min:8', 'max:256'],
            'purpose_code' => ['required', Rule::in(['career_guidance', 'portfolio_review', 'industry_project', 'higher_education'])],
            'safeguarding_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'consent_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'starts_at' => ['required', 'date'], 'expires_at' => ['required', 'date', 'after:starts_at'],
        ])));
    }

    public function engagement(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->recordEngagement($request->user(), $request->validate([
            'engagement_key' => ['required', 'string', 'min:16', 'max:180'], 'alumni_profile_id' => ['required', 'uuid'],
            'engagement_type' => ['required', Rule::in(['event', 'survey', 'mentoring', 'guest_session', 'volunteering', 'giving'])],
            'purpose_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'consent_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'outcome_checksum' => ['nullable', 'regex:/^[a-f0-9]{64}$/'],
            'scheduled_at' => ['required', 'date'], 'completed_at' => ['nullable', 'date', 'after_or_equal:scheduled_at'],
        ])));
    }

    public function reconciliation(Request $request, GovernedCareerAlumniOperations $operations): JsonResponse
    {
        return $this->created($operations->reconcile($request->user(), $request->validate([
            'reconciliation_key' => ['required', 'string', 'min:16', 'max:180'],
            'snapshot_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'portfolio_count' => ['required', 'integer', 'min:0'], 'evidence_item_count' => ['required', 'integer', 'min:0'],
            'publication_count' => ['required', 'integer', 'min:0'], 'opportunity_count' => ['required', 'integer', 'min:0'],
            'application_count' => ['required', 'integer', 'min:0'], 'placement_count' => ['required', 'integer', 'min:0'],
            'alumni_count' => ['required', 'integer', 'min:0'], 'mentorship_count' => ['required', 'integer', 'min:0'],
            'engagement_count' => ['required', 'integer', 'min:0'],
            'control_count' => ['required', 'integer', 'min:22', 'max:22'],
            'passed_control_count' => ['required', 'integer', 'min:22', 'max:22'],
            'blocking_item_count' => ['required', 'integer', 'min:0', 'max:0'], 'verified_at' => ['required', 'date'],
        ])));
    }

    private function created(array $result): JsonResponse
    {
        return response()->json($result, $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
