<?php

namespace App\Http\Controllers\Api\V1\StudentCare;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Sis\Models\SisPortalIdentity;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class StudentCareQueryController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'student_care.overview.read');

        $familyRequests = $this->familyRequests($scope);
        $appointments = $this->familyAppointments($scope);
        $complaints = $this->familyComplaints($scope);
        $incidents = $this->safetyIncidents($scope);
        $clinic = $this->clinicEncounters($scope);
        $behaviour = $this->behaviourIncidents($scope);
        $plans = $this->interventionPlans($scope);

        return $this->document('student_care_overviews', $scope, [
            'role_scope' => $scope['role_scope'],
            'family' => [
                'open_requests' => (clone $familyRequests)->whereNotIn('status', ['resolved', 'rejected'])->count(),
                'appointments_due' => (clone $appointments)->whereIn('status', ['offered', 'confirmed'])->where('ends_at', '>=', now())->count(),
                'open_complaints' => (clone $complaints)->whereNotIn('status', ['decided', 'closed'])->count(),
            ],
            'safety' => [
                'active_incidents' => (clone $incidents)->where('command_state', '!=', 'resolved')->count(),
                'critical_incidents' => (clone $incidents)->where('command_state', '!=', 'resolved')->where('severity', 'critical')->count(),
                'scheduled_drills' => $this->safetyDrills($scope)->where('status', 'scheduled')->count(),
            ],
            'wellbeing' => [
                'clinic_follow_ups' => (clone $clinic)->whereNotNull('follow_up_due_at')->where('follow_up_due_at', '<=', now()->addDays(7))->count(),
                'behaviour_review' => (clone $behaviour)->where('status', 'pending_review')->count(),
                'active_plans' => (clone $plans)->whereIn('status', ['active', 'approved'])->count(),
            ],
            'privacy_boundary' => $this->privacyBoundary(),
            'capabilities' => $this->capabilities($request),
        ]);
    }

    public function familyServices(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'family_engagement.services.read');
        [$page, $perPage] = $this->pagination($request);
        $requests = $this->familyRequests($scope);
        $total = (clone $requests)->count();
        $requestRows = $requests->select([
            'requests.id', 'requests.request_type', 'requests.routing_code', 'requests.priority',
            'requests.status', 'requests.submitted_at', 'requests.sla_due_at', 'requests.closed_at',
        ])->selectSub(function (Builder $query): void {
            $query->from('family_engagement_request_events as events')->selectRaw('COALESCE(MAX(events.sequence), 1)')
                ->whereColumn('events.request_id', 'requests.id');
        }, 'current_sequence')->orderBy('requests.sla_due_at')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $appointments = $this->familyAppointments($scope)->select([
            'appointments.id', 'appointments.purpose_code', 'appointments.channel', 'appointments.timezone',
            'appointments.starts_at', 'appointments.ends_at', 'appointments.status', 'appointments.confirmed_at',
        ])->where('appointments.ends_at', '>=', now()->subDay())->orderBy('appointments.starts_at')->limit(100)->get();

        $complaints = $this->familyComplaints($scope)->select([
            'complaints.id', 'complaints.category_code', 'complaints.severity', 'complaints.status',
            'complaints.submitted_at', 'complaints.sla_due_at', 'complaints.decided_at',
        ])->selectSub(function (Builder $query): void {
            $query->from('family_engagement_appeals as appeals')->selectRaw('COUNT(*)')
                ->whereColumn('appeals.complaint_id', 'complaints.id');
        }, 'appeal_count')->orderByRaw("CASE complaints.severity WHEN 'critical' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")
            ->orderBy('complaints.sla_due_at')->limit(100)->get();

        return $this->document('family_service_views', $scope, [
            'role_scope' => $scope['role_scope'], 'requests' => $requestRows,
            'appointments' => $appointments, 'complaints' => $complaints,
            'privacy_boundary' => $this->privacyBoundary(), 'capabilities' => $this->capabilities($request),
        ], $this->pageMeta($page, $perPage, $total));
    }

    public function familyConsents(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'family_engagement.consents.read');
        $receipts = DB::table('family_engagement_consent_receipts as receipts')
            ->joinSub($this->familyAuthorities($scope)->select('authorities.id'), 'scoped_authorities', 'scoped_authorities.id', '=', 'receipts.authority_id');
        if ($scope['portal_scoped']) {
            $receipts->whereIn('receipts.student_reference_hash', $scope['student_reference_hashes']);
        }
        $campaigns = DB::table('family_engagement_consent_campaigns as campaigns')
            ->joinSub((clone $receipts)->select('receipts.campaign_id')->distinct(), 'visible_campaigns', 'visible_campaigns.campaign_id', '=', 'campaigns.id')
            ->where('campaigns.tenant_id', $scope['tenant_id'])
            ->select(['campaigns.id', 'campaigns.purpose_code', 'campaigns.version', 'campaigns.status', 'campaigns.opens_at', 'campaigns.closes_at'])
            ->selectSub((clone $receipts)->selectRaw('COUNT(*)')->whereColumn('receipts.campaign_id', 'campaigns.id'), 'decision_count')
            ->selectSub((clone $receipts)->selectRaw("COUNT(*) FILTER (WHERE receipts.decision = 'granted')")->whereColumn('receipts.campaign_id', 'campaigns.id'), 'granted_count')
            ->selectSub((clone $receipts)->selectRaw("COUNT(*) FILTER (WHERE receipts.decision = 'declined')")->whereColumn('receipts.campaign_id', 'campaigns.id'), 'declined_count')
            ->selectSub((clone $receipts)->selectRaw("COUNT(*) FILTER (WHERE receipts.decision = 'withdrawn')")->whereColumn('receipts.campaign_id', 'campaigns.id'), 'withdrawn_count')
            ->orderByDesc('campaigns.closes_at')->limit(100)->get();

        $authorityRows = $this->familyAuthorities($scope)->select([
            'authorities.id', 'authorities.relationship_code', 'authorities.allowed_purposes',
            'authorities.status', 'authorities.verified_at', 'authorities.expires_at', 'authorities.revoked_at',
        ])->orderBy('authorities.expires_at')->limit(100)->get()->map(fn (object $row): array => [
            ...((array) $row), 'allowed_purposes' => $this->jsonArray($row->allowed_purposes),
        ])->values();

        return $this->document('family_consent_views', $scope, [
            'role_scope' => $scope['role_scope'], 'authorities' => $authorityRows, 'campaigns' => $campaigns,
            'privacy_boundary' => $this->privacyBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function safetyReadiness(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'campus_safety.readiness.read');
        $plans = $this->safetyPlans($scope)->select(['plans.id', 'plans.hazard_code', 'plans.review_due_on', 'plans.status'])
            ->orderBy('plans.review_due_on')->get();
        $drills = $this->safetyDrills($scope)->select([
            'drills.id', 'drills.risk_plan_id', 'drills.drill_type', 'drills.status',
            'drills.scheduled_at', 'drills.started_at', 'drills.completed_at',
        ])->orderByDesc('drills.scheduled_at')->limit(100)->get();
        $drillIds = $drills->pluck('id');
        $observations = $drillIds->isEmpty() ? collect() : DB::table('campus_safety_drill_observations')
            ->whereIn('drill_id', $drillIds)->select(['drill_id', 'zone_code', 'expected_count', 'accounted_count', 'exception_count', 'observed_at'])
            ->orderBy('zone_code')->get()->groupBy('drill_id');

        return $this->document('campus_safety_readiness_views', $scope, [
            'role_scope' => $scope['role_scope'], 'risk_plans' => $plans,
            'drills' => $drills->map(fn (object $row): array => [...((array) $row), 'observations' => ($observations->get($row->id) ?? collect())->values()])->values(),
            'device_boundary' => ['roster_detail_disclosed' => false, 'route_map_disclosed' => false, 'contact_tree_disclosed' => false],
            'capabilities' => $this->capabilities($request),
        ]);
    }

    public function safetyCommand(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'campus_safety.command.read');
        $incidents = $this->safetyIncidents($scope)->select([
            'incidents.id', 'incidents.risk_plan_id', 'incidents.incident_type', 'incidents.severity',
            'incidents.command_state', 'incidents.opened_at', 'incidents.resolved_at',
        ])->selectSub(function (Builder $query): void {
            $query->from('campus_safety_incident_events as events')->selectRaw('COALESCE(MAX(events.sequence), 1)')
                ->whereColumn('events.incident_id', 'incidents.id');
        }, 'current_sequence')->orderByRaw("CASE incidents.severity WHEN 'critical' THEN 0 WHEN 'major' THEN 1 ELSE 2 END")
            ->orderByDesc('incidents.opened_at')->limit(100)->get();
        $incidentIds = $incidents->pluck('id');
        $snapshots = $incidentIds->isEmpty() ? collect() : DB::table('campus_safety_accountability_snapshots as snapshots')
            ->whereIn('snapshots.incident_id', $incidentIds)->select([
                'snapshots.id', 'snapshots.incident_id', 'snapshots.expected_count', 'snapshots.safe_count',
                'snapshots.assisted_count', 'snapshots.missing_count', 'snapshots.unknown_count', 'snapshots.captured_at',
            ])->orderByDesc('snapshots.captured_at')->get()->groupBy('incident_id');
        $sessions = $incidentIds->isEmpty() ? collect() : DB::table('campus_safety_reunification_sessions as sessions')
            ->whereIn('sessions.incident_id', $incidentIds)->select(['sessions.id', 'sessions.incident_id', 'sessions.site_code', 'sessions.status', 'sessions.opened_at', 'sessions.closed_at'])
            ->orderByDesc('sessions.opened_at')->get()->groupBy('incident_id');
        $sessionIds = $sessions->flatten()->pluck('id');
        $receipts = $sessionIds->isEmpty() ? collect() : DB::table('campus_safety_reunification_receipts as receipts')
            ->whereIn('receipts.session_id', $sessionIds)
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('receipts.student_reference_hash', $scope['student_reference_hashes']))
            ->select(['receipts.id', 'receipts.session_id', 'receipts.released_at'])->get()->groupBy('session_id');
        $updates = $incidentIds->isEmpty() ? collect() : DB::table('campus_safety_public_updates')
            ->whereIn('incident_id', $incidentIds)->select(['id', 'incident_id', 'audience_code', 'issued_at'])
            ->orderByDesc('issued_at')->get()->groupBy('incident_id');

        return $this->document('campus_safety_command_views', $scope, [
            'role_scope' => $scope['role_scope'],
            'incidents' => $incidents->map(fn (object $row): array => [
                ...((array) $row),
                'accountability_snapshots' => ($snapshots->get($row->id) ?? collect())->values(),
                'reunification_sessions' => ($sessions->get($row->id) ?? collect())->map(fn (object $session): array => [
                    ...((array) $session), 'visible_release_count' => ($receipts->get($session->id) ?? collect())->count(),
                ])->values(),
                'public_updates' => ($updates->get($row->id) ?? collect())->values(),
            ])->values(),
            'privacy_boundary' => $this->privacyBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function wellbeingSupport(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'wellbeing.support.read');
        $clinic = $this->clinicEncounters($scope)->select([
            'encounters.id', 'encounters.symptom_codes', 'encounters.action_code', 'encounters.disposition_code',
            'encounters.guardian_notification_status', 'encounters.emergency_override', 'encounters.occurred_at', 'encounters.follow_up_due_at',
        ])->orderByDesc('encounters.occurred_at')->limit(100)->get()->map(fn (object $row): array => [
            ...((array) $row), 'symptom_codes' => $this->jsonArray($row->symptom_codes),
        ])->values();
        $behaviour = $this->behaviourIncidents($scope)->select([
            'incidents.id', 'incidents.category_code', 'incidents.severity', 'incidents.points_delta',
            'incidents.status', 'incidents.guardian_ack_status', 'incidents.occurred_at',
        ])->orderByDesc('incidents.occurred_at')->limit(150)->get();
        $plans = $this->interventionPlans($scope)->select([
            'plans.id', 'plans.source_type', 'plans.status', 'plans.starts_on', 'plans.ends_on', 'plans.expires_at',
        ])->selectSub(function (Builder $query): void {
            $query->from('wellbeing_intervention_reviews as reviews')->selectRaw('MAX(reviews.next_review_at)')
                ->whereColumn('reviews.plan_id', 'plans.id');
        }, 'next_review_at')->orderBy('plans.ends_on')->limit(100)->get();
        $consents = DB::table('wellbeing_consent_receipts as consents')
            ->where('consents.tenant_id', $scope['tenant_id'])
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('consents.student_reference_hash', $scope['student_reference_hashes']))
            ->when(! $scope['portal_scoped'], fn (Builder $query) => $query->whereIn('consents.student_reference_hash', $this->campusStudentReferenceHashes($scope)))
            ->select(['consents.id', 'consents.purpose_code', 'consents.status', 'consents.effective_at', 'consents.expires_at', 'consents.revoked_at'])
            ->orderByDesc('consents.effective_at')->limit(150)->get();

        return $this->document('wellbeing_support_views', $scope, [
            'role_scope' => $scope['role_scope'], 'clinic_encounters' => $clinic,
            'behaviour_evidence' => $behaviour, 'intervention_plans' => $plans, 'consents' => $consents,
            'privacy_boundary' => $this->privacyBoundary(), 'capabilities' => $this->capabilities($request),
        ]);
    }

    public function wellbeingRestricted(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        abort_if($scope['portal_scoped'], 403, 'Portal identities cannot enumerate restricted casework.');
        Gate::forUser($request->user())->authorize('wellbeing.safeguarding');
        $cases = DB::table('wellbeing_safeguarding_cases as cases')
            ->where('cases.tenant_id', $scope['tenant_id'])->where('cases.campus_id', $scope['campus_id'])
            ->select(['cases.id', 'cases.category_code', 'cases.risk_level', 'cases.status', 'cases.retention_hold', 'cases.occurred_at', 'cases.closed_at'])
            ->selectSub(function (Builder $query): void {
                $query->from('wellbeing_safeguarding_events as events')->selectRaw('COALESCE(MAX(events.sequence), 1)')
                    ->whereColumn('events.case_id', 'cases.id');
            }, 'current_sequence')
            ->selectSub(function (Builder $query): void {
                $query->from('wellbeing_safeguarding_events as events')->select('events.transition_code')
                    ->whereColumn('events.case_id', 'cases.id')->orderByDesc('events.sequence')->limit(1);
            }, 'latest_transition')
            ->orderByRaw("CASE cases.risk_level WHEN 'critical' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")
            ->orderBy('cases.occurred_at')->limit(100)->get();

        return $this->document('wellbeing_restricted_views', $scope, [
            'role_scope' => 'restricted_staff', 'cases' => $cases,
            'disclosure_boundary' => [
                'subject_identity_disclosed' => false, 'case_narrative_disclosed' => false,
                'owner_identity_disclosed' => false, 'evidence_checksums_disclosed' => false,
            ],
            'capabilities' => $this->capabilities($request),
        ]);
    }

    /** @return array<string,mixed> */
    private function scope(Request $request): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');
        abort_unless(is_string($campusId), 422, 'Campus context is required.');
        $identity = SisPortalIdentity::query()->where('institution_id', $institutionId)
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        $membership = TenantMembership::query()->where('tenant_id', $context->tenantId())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        $studentIds = [];
        $guardianId = null;
        if ($identity?->role_type === 'student' && is_string($identity->student_id)) {
            $studentIds = [$identity->student_id];
        } elseif ($identity?->role_type === 'guardian' && is_string($identity->guardian_id)) {
            $guardianId = $identity->guardian_id;
            $studentIds = DB::table('student_guardians as links')->join('students', 'students.id', '=', 'links.student_id')
                ->where('links.guardian_id', $guardianId)->where('students.institution_id', $institutionId)
                ->where('students.status', 'active')->pluck('students.id')->all();
        }
        $students = $studentIds === [] ? collect() : DB::table('students')->where('institution_id', $institutionId)
            ->whereIn('id', $studentIds)->select(['id', 'student_number'])->get();
        $referenceHashes = $students->flatMap(fn (object $student): array => [
            $this->referenceHash((string) $student->id), $this->referenceHash((string) $student->student_number),
        ])->unique()->values()->all();
        $portalScoped = $identity !== null;
        if ($portalScoped) {
            abort_if($studentIds === [], 404, 'The portal identity has no active learner scope.');
            $campusAuthorized = DB::table('enrollments')->whereIn('student_id', $studentIds)
                ->where('campus_id', $campusId)->where('status', 'active')->whereNull('ended_on')->exists();
            abort_unless($campusAuthorized, 403, 'The portal identity is not authorized for the selected campus.');
        }
        $roleKey = $membership instanceof TenantMembership ? Str::lower((string) $membership->role_key) : '';

        return [
            'tenant_id' => $context->tenantId(), 'institution_id' => $institutionId, 'campus_id' => $campusId,
            'portal_scoped' => $portalScoped, 'role_scope' => $portalScoped ? $identity->role_type : (Str::contains($roleKey, 'teacher') ? 'teacher' : 'institution'),
            'student_ids' => $studentIds, 'student_reference_hashes' => $referenceHashes, 'guardian_id' => $guardianId,
        ];
    }

    /** @param array<string,mixed> $scope */
    private function authorizeRead(Request $request, array $scope, string $ability): void
    {
        Gate::forUser($request->user())->authorize($scope['portal_scoped'] ? 'sis.portal.self' : $ability);
    }

    /** @param array<string,mixed> $scope */
    private function familyAuthorities(array $scope): Builder
    {
        return DB::table('family_engagement_guardian_authorities as authorities')
            ->where('authorities.tenant_id', $scope['tenant_id'])->where('authorities.campus_id', $scope['campus_id'])
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('authorities.student_reference_hash', $scope['student_reference_hashes']));
    }

    /** @param array<string,mixed> $scope */
    private function familyRequests(array $scope): Builder
    {
        return DB::table('family_engagement_requests as requests')->where('requests.tenant_id', $scope['tenant_id'])
            ->where('requests.campus_id', $scope['campus_id'])
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('requests.student_reference_hash', $scope['student_reference_hashes']));
    }

    /** @param array<string,mixed> $scope */
    private function familyAppointments(array $scope): Builder
    {
        return DB::table('family_engagement_appointments as appointments')->where('appointments.tenant_id', $scope['tenant_id'])
            ->where('appointments.campus_id', $scope['campus_id'])
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('appointments.student_reference_hash', $scope['student_reference_hashes']));
    }

    /** @param array<string,mixed> $scope */
    private function familyComplaints(array $scope): Builder
    {
        return DB::table('family_engagement_complaints as complaints')->where('complaints.tenant_id', $scope['tenant_id'])
            ->where('complaints.campus_id', $scope['campus_id'])
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('complaints.student_reference_hash', $scope['student_reference_hashes']));
    }

    /** @param array<string,mixed> $scope */
    private function safetyPlans(array $scope): Builder
    {
        return DB::table('campus_safety_risk_plans as plans')->where('plans.tenant_id', $scope['tenant_id'])->where('plans.campus_id', $scope['campus_id']);
    }

    /** @param array<string,mixed> $scope */
    private function safetyDrills(array $scope): Builder
    {
        return DB::table('campus_safety_drills as drills')->where('drills.tenant_id', $scope['tenant_id'])->where('drills.campus_id', $scope['campus_id']);
    }

    /** @param array<string,mixed> $scope */
    private function safetyIncidents(array $scope): Builder
    {
        return DB::table('campus_safety_incidents as incidents')->where('incidents.tenant_id', $scope['tenant_id'])->where('incidents.campus_id', $scope['campus_id']);
    }

    /** @param array<string,mixed> $scope */
    private function clinicEncounters(array $scope): Builder
    {
        return DB::table('wellbeing_clinic_encounters as encounters')->where('encounters.tenant_id', $scope['tenant_id'])
            ->where('encounters.campus_id', $scope['campus_id'])
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('encounters.student_reference_hash', $scope['student_reference_hashes']));
    }

    /** @param array<string,mixed> $scope */
    private function behaviourIncidents(array $scope): Builder
    {
        return DB::table('wellbeing_behaviour_incidents as incidents')->where('incidents.tenant_id', $scope['tenant_id'])
            ->where('incidents.campus_id', $scope['campus_id'])
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('incidents.student_reference_hash', $scope['student_reference_hashes']));
    }

    /** @param array<string,mixed> $scope */
    private function interventionPlans(array $scope): Builder
    {
        $query = DB::table('wellbeing_intervention_plans as plans')->where('plans.tenant_id', $scope['tenant_id']);
        if ($scope['portal_scoped']) {
            return $query->whereIn('plans.student_reference_hash', $scope['student_reference_hashes']);
        }

        return $query->where(function (Builder $query) use ($scope): void {
            $query->where(fn (Builder $source) => $source->where('plans.source_type', 'clinic')->whereIn('plans.source_id', $this->clinicEncounters($scope)->select('encounters.id')))
                ->orWhere(fn (Builder $source) => $source->where('plans.source_type', 'behaviour')->whereIn('plans.source_id', $this->behaviourIncidents($scope)->select('incidents.id')))
                ->orWhere(fn (Builder $source) => $source->where('plans.source_type', 'safeguarding')->whereIn('plans.source_id', DB::table('wellbeing_safeguarding_cases')->select('id')->where('tenant_id', $scope['tenant_id'])->where('campus_id', $scope['campus_id'])));
        });
    }

    /**
     * @param  array<string,mixed>  $scope
     * @return list<string>
     */
    private function campusStudentReferenceHashes(array $scope): array
    {
        return DB::table('students')->join('enrollments', 'enrollments.student_id', '=', 'students.id')
            ->where('students.institution_id', $scope['institution_id'])->where('enrollments.campus_id', $scope['campus_id'])
            ->where('enrollments.status', 'active')->whereNull('enrollments.ended_on')
            ->select(['students.id', 'students.student_number'])->distinct()->get()
            ->flatMap(fn (object $student): array => [$this->referenceHash((string) $student->id), $this->referenceHash((string) $student->student_number)])
            ->unique()->values()->all();
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'transition_family_request' => 'family_engagement.resolve', 'confirm_appointment' => 'family_engagement.appointment',
            'record_consent' => 'family_engagement.consent', 'resolve_complaint' => 'family_engagement.resolve',
            'manage_safety_plan' => 'campus_safety.plan', 'complete_drill' => 'campus_safety.drill',
            'transition_incident' => 'campus_safety.command', 'capture_accountability' => 'campus_safety.accountability',
            'manage_reunification' => 'campus_safety.reunification', 'issue_public_update' => 'campus_safety.communicate',
            'record_clinic_encounter' => 'wellbeing.clinical', 'record_behaviour' => 'wellbeing.behaviour',
            'manage_intervention' => 'wellbeing.manage', 'approve_intervention' => 'wellbeing.approve',
            'manage_safeguarding' => 'wellbeing.safeguarding', 'disclose_restricted' => 'wellbeing.disclose',
        ])->mapWithKeys(fn (string $ability, string $key): array => [$key => Gate::forUser($request->user())->allows($ability)])->all();
    }

    /** @return array<string,bool> */
    private function privacyBoundary(): array
    {
        return [
            'direct_identity_disclosed' => false, 'guardian_destination_disclosed' => false,
            'clinical_narrative_disclosed' => false, 'safeguarding_narrative_disclosed' => false,
            'actor_hashes_disclosed' => false, 'evidence_checksums_disclosed' => false,
        ];
    }

    /** @return array{int,int} */
    private function pagination(Request $request): array
    {
        $validated = validator($request->query(), ['page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:10', 'max:100']])->validate();

        return [(int) ($validated['page'] ?? 1), (int) ($validated['per_page'] ?? 25)];
    }

    /** @return array{page:int,per_page:int,total:int,last_page:int} */
    private function pageMeta(int $page, int $perPage, int $total): array
    {
        return ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))];
    }

    /**
     * @param  array<string,mixed>  $scope
     * @param  array<string,mixed>  $attributes
     * @param  array<string,int>|null  $meta
     */
    private function document(string $type, array $scope, array $attributes, ?array $meta = null): JsonResponse
    {
        $document = ['data' => ['type' => $type, 'id' => $scope['institution_id'].':'.$scope['campus_id'].':'.$scope['role_scope'], 'attributes' => $attributes]];
        if ($meta !== null) {
            $document['meta'] = $meta;
        }

        return response()->json($document);
    }

    /** @return array<mixed> */
    private function jsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            return json_decode($value, true) ?: [];
        }

        return [];
    }

    private function referenceHash(string $value): string
    {
        return hash('sha256', trim(mb_strtolower($value)));
    }
}
