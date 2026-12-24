<?php

namespace App\Http\Controllers\Api\V1\Learning;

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

final class LmsCommunicationsQueryController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'lms.overview.read');
        $courses = $this->courseScope($scope);
        $courseIds = (clone $courses)->select('courses.id');
        $enrollments = DB::table('lms_enrollments')->whereIn('lms_course_id', (clone $courseIds));
        if ($scope['portal_scoped']) {
            $enrollments->whereIn('student_id', $scope['student_ids']);
        }
        $submissions = DB::table('lms_submissions as submissions')
            ->join('lms_assignments as assignments', 'assignments.id', '=', 'submissions.lms_assignment_id')
            ->whereIn('assignments.lms_course_id', (clone $courseIds));
        if ($scope['portal_scoped']) {
            $submissions->whereIn('submissions.student_id', $scope['student_ids']);
        }
        $live = $this->liveSessionScope($scope);
        $campaigns = $this->communicationScope($scope);

        return response()->json(['data' => [
            'type' => 'lms_communication_overviews',
            'id' => $scope['institution_id'].':'.$scope['role_scope'],
            'attributes' => [
                'role_scope' => $scope['role_scope'],
                'courses' => [
                    'total' => (clone $courses)->count(),
                    'published' => (clone $courses)->where('courses.status', 'published')->count(),
                ],
                'enrollments' => [
                    'active' => (clone $enrollments)->where('status', 'active')->count(),
                    'completed' => (clone $enrollments)->where('status', 'completed')->count(),
                    'average_progress_basis_points' => (int) round((float) ((clone $enrollments)->avg('progress_basis_points') ?? 0)),
                ],
                'assessments' => [
                    'submitted' => (clone $submissions)->where('submissions.status', 'submitted')->count(),
                    'graded' => (clone $submissions)->whereIn('submissions.status', ['graded', 'published'])->count(),
                ],
                'live_classes' => [
                    'scheduled' => (clone $live)->whereIn('sessions.status', ['scheduled', 'live'])->count(),
                    'completed' => (clone $live)->where('sessions.status', 'completed')->count(),
                ],
                'communications' => [
                    'visible_campaigns' => (clone $campaigns)->count(),
                    'awaiting_decision' => (clone $campaigns)->where('campaigns.status', 'draft')->count(),
                ],
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function courses(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'lms.courses.read');
        $validated = validator($request->query(), [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:24'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $query = $this->courseScope($scope)
            ->leftJoin('subject_offerings as offerings', 'offerings.id', '=', 'courses.subject_offering_id')
            ->leftJoin('subjects', 'subjects.id', '=', 'offerings.subject_id')
            ->leftJoin('users as teachers', 'teachers.id', '=', 'offerings.teacher_user_id');
        if (isset($validated['status'])) {
            $query->where('courses.status', $validated['status']);
        }
        if (isset($validated['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $validated['q']).'%';
            $query->where(fn (Builder $query) => $query->whereLike('courses.code', $term)->orWhereLike('courses.title', $term));
        }
        $total = (clone $query)->count('courses.id');
        $rows = $query->select([
            'courses.id', 'courses.code', 'courses.title', 'courses.summary', 'courses.version',
            'courses.status', 'courses.subject_offering_id', 'courses.published_at',
            'subjects.code as subject_code', 'subjects.name as subject_name', 'teachers.name as teacher_name',
        ])->orderByRaw("CASE WHEN courses.status = 'published' THEN 0 ELSE 1 END")
            ->orderBy('courses.title')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $ids = $rows->pluck('id');
        $sections = $ids->isEmpty() ? collect() : DB::table('lms_course_sections as sections')
            ->whereIn('sections.lms_course_id', $ids)
            ->select(['sections.id', 'sections.lms_course_id', 'sections.title', 'sections.position', 'sections.release_at'])
            ->orderBy('sections.position')->get();
        $sectionIds = $sections->pluck('id');
        $items = $sectionIds->isEmpty() ? collect() : DB::table('lms_learning_items')
            ->whereIn('lms_course_section_id', $sectionIds)
            ->select(['id', 'lms_course_section_id', 'kind', 'title', 'position', 'required', 'release_at'])
            ->orderBy('position')->get()->groupBy('lms_course_section_id');
        $sections = $sections->map(fn ($section): array => [
            ...((array) $section),
            'items' => ($items->get($section->id) ?? collect())->values(),
        ])->groupBy('lms_course_id');
        $enrollmentSummary = $ids->isEmpty() ? collect() : DB::table('lms_enrollments')
            ->whereIn('lms_course_id', $ids)
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('student_id', $scope['student_ids']))
            ->select('lms_course_id')->selectRaw('COUNT(*) as enrollment_count')
            ->selectRaw('COALESCE(AVG(progress_basis_points), 0) as average_progress_basis_points')
            ->groupBy('lms_course_id')->get()->keyBy('lms_course_id');

        return response()->json([
            'data' => $rows->map(function ($row) use ($sections, $enrollmentSummary, $scope): array {
                $summary = $enrollmentSummary->get($row->id);

                return [
                    'type' => 'lms_courses', 'id' => $row->id,
                    'attributes' => [
                        ...((array) $row),
                        'role_scope' => $scope['role_scope'],
                        'sections' => ($sections->get($row->id) ?? collect())->values(),
                        'enrollment_count' => (int) ($summary->enrollment_count ?? 0),
                        'average_progress_basis_points' => (int) round((float) ($summary->average_progress_basis_points ?? 0)),
                    ],
                ];
            })->values(),
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    public function assessments(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'lms.assessments.read');
        $courseIds = $this->courseScope($scope)->select('courses.id');
        $assignments = DB::table('lms_assignments as assignments')
            ->join('lms_courses as courses', 'courses.id', '=', 'assignments.lms_course_id')
            ->whereIn('assignments.lms_course_id', (clone $courseIds))
            ->select(['assignments.id', 'assignments.lms_course_id', 'assignments.title', 'assignments.max_score_basis_points', 'assignments.attempt_limit', 'assignments.opens_at', 'assignments.due_at', 'assignments.status', 'courses.code as course_code', 'courses.title as course_title'])
            ->orderByRaw('assignments.due_at NULLS LAST')->limit(250)->get();
        $assignmentIds = $assignments->pluck('id');
        $submissions = $assignmentIds->isEmpty() ? collect() : DB::table('lms_submissions as submissions')
            ->join('students', 'students.id', '=', 'submissions.student_id')
            ->whereIn('submissions.lms_assignment_id', $assignmentIds)
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('submissions.student_id', $scope['student_ids']))
            ->select([
                'submissions.id', 'submissions.lms_assignment_id', 'submissions.student_id', 'submissions.attempt_number',
                'submissions.status', 'submissions.artifact_checksum', 'submissions.score_basis_points',
                'submissions.grading_version', 'submissions.submitted_at', 'submissions.graded_at',
                'students.student_number', 'students.given_name', 'students.middle_name', 'students.family_name',
            ])->orderByDesc('submissions.submitted_at')->limit(500)->get()
            ->map(fn ($row): array => [...((array) $row), 'student_name' => $this->personName($row)])->values();
        $quizzes = DB::table('lms_quizzes as quizzes')->join('lms_courses as courses', 'courses.id', '=', 'quizzes.lms_course_id')
            ->whereIn('quizzes.lms_course_id', (clone $courseIds))
            ->select(['quizzes.id', 'quizzes.lms_course_id', 'quizzes.title', 'quizzes.attempt_limit', 'quizzes.pass_basis_points', 'quizzes.randomize_questions', 'quizzes.status', 'courses.code as course_code', 'courses.title as course_title'])
            ->orderBy('courses.title')->orderBy('quizzes.title')->limit(250)->get();
        $quizIds = $quizzes->pluck('id');
        $attempts = $quizIds->isEmpty() ? collect() : DB::table('lms_quiz_attempts as attempts')
            ->join('students', 'students.id', '=', 'attempts.student_id')
            ->whereIn('attempts.lms_quiz_id', $quizIds)
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('attempts.student_id', $scope['student_ids']))
            ->select(['attempts.id', 'attempts.lms_quiz_id', 'attempts.student_id', 'attempts.attempt_number', 'attempts.status', 'attempts.score_basis_points', 'attempts.started_at', 'attempts.submitted_at', 'students.student_number', 'students.given_name', 'students.middle_name', 'students.family_name'])
            ->orderByDesc('attempts.started_at')->limit(500)->get()
            ->map(fn ($row): array => [...((array) $row), 'student_name' => $this->personName($row)])->values();

        return response()->json(['data' => [
            'type' => 'lms_assessment_views', 'id' => $scope['academic_session_id'],
            'attributes' => [
                'role_scope' => $scope['role_scope'], 'assignments' => $assignments,
                'submissions' => $submissions, 'quizzes' => $quizzes, 'quiz_attempts' => $attempts,
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function gradebook(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'lms.gradebook.read');
        $courseIds = $this->courseScope($scope)->select('courses.id');
        $query = DB::table('lms_gradebook_entries as entries')
            ->join('lms_courses as courses', 'courses.id', '=', 'entries.lms_course_id')
            ->join('students', 'students.id', '=', 'entries.student_id')
            ->where('entries.institution_id', $scope['institution_id'])
            ->where('entries.academic_session_id', $scope['academic_session_id'])
            ->whereIn('entries.lms_course_id', $courseIds)
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('entries.student_id', $scope['student_ids']));
        $entries = $query->select([
            'entries.id', 'entries.lms_course_id', 'entries.student_id', 'entries.source_type',
            'entries.source_id', 'entries.score_basis_points', 'entries.grading_version',
            'entries.status', 'entries.published_at', 'courses.code as course_code',
            'courses.title as course_title', 'students.student_number', 'students.given_name',
            'students.middle_name', 'students.family_name',
        ])->orderBy('courses.title')->orderBy('students.student_number')->limit(1000)->get()
            ->map(fn ($row): array => [...((array) $row), 'student_name' => $this->personName($row)])->values();

        return response()->json(['data' => [
            'type' => 'lms_gradebook_views', 'id' => $scope['academic_session_id'],
            'attributes' => [
                'role_scope' => $scope['role_scope'], 'entries' => $entries,
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function liveClasses(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'live_classes.sessions.read');
        $sessions = $this->liveSessionScope($scope)
            ->leftJoin('lms_courses as courses', 'courses.id', '=', 'sessions.lms_course_id')
            ->leftJoin('academic_sections as sections', 'sections.id', '=', 'sessions.academic_section_id')
            ->select([
                'sessions.id', 'sessions.lms_course_id', 'sessions.academic_section_id', 'sessions.provider',
                'sessions.title', 'sessions.timezone', 'sessions.starts_at', 'sessions.ends_at',
                'sessions.join_policy', 'sessions.recording_policy', 'sessions.status',
                'courses.code as course_code', 'courses.title as course_title',
                'sections.code as section_code', 'sections.name as section_name',
            ])->orderByDesc('sessions.starts_at')->limit(250)->get();
        $sessionIds = $sessions->pluck('id');
        $events = $sessionIds->isEmpty() ? collect() : DB::table('live_class_attendance_events')
            ->whereIn('live_class_session_id', $sessionIds)
            ->when($scope['portal_scoped'], fn (Builder $query) => $query->whereIn('student_id', $scope['student_ids']))
            ->select('live_class_session_id')->selectRaw("COUNT(*) FILTER (WHERE event_type = 'joined') as joined_events")
            ->selectRaw("COUNT(*) FILTER (WHERE event_type = 'left') as left_events")
            ->selectRaw('MAX(occurred_at) as last_event_at')->groupBy('live_class_session_id')->get()->keyBy('live_class_session_id');

        return response()->json(['data' => [
            'type' => 'live_class_views', 'id' => $scope['academic_session_id'],
            'attributes' => [
                'role_scope' => $scope['role_scope'],
                'sessions' => $sessions->map(fn ($row): array => [
                    ...((array) $row),
                    'attendance' => (array) ($events->get($row->id) ?? (object) ['joined_events' => 0, 'left_events' => 0, 'last_event_at' => null]),
                ])->values(),
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function communications(Request $request): JsonResponse
    {
        $scope = $this->scope($request);
        $this->authorizeRead($request, $scope, 'communications.campaigns.read');
        $campaigns = $this->communicationScope($scope)
            ->select([
                'campaigns.id', 'campaigns.name', 'campaigns.kind', 'campaigns.template_key',
                'campaigns.channels', 'campaigns.consent_basis', 'campaigns.timezone',
                'campaigns.quiet_hours_start', 'campaigns.quiet_hours_end', 'campaigns.status',
                'campaigns.approved_at', 'campaigns.scheduled_for', 'campaigns.created_at',
            ])->orderByDesc('campaigns.created_at')->limit(250)->get();
        $campaignIds = $campaigns->pluck('id');
        $deliveries = $campaignIds->isEmpty() ? collect() : $this->deliveryScope(
            DB::table('communication_deliveries')->whereIn('communication_campaign_id', $campaignIds),
            $scope,
        )->select(['communication_campaign_id', 'channel', 'status'])
            ->selectRaw('COUNT(*) as aggregate')->groupBy(['communication_campaign_id', 'channel', 'status'])
            ->get()->groupBy('communication_campaign_id');

        return response()->json(['data' => [
            'type' => 'communication_campaign_views', 'id' => $scope['institution_id'],
            'attributes' => [
                'role_scope' => $scope['role_scope'],
                'campaigns' => $campaigns->map(fn ($row): array => [
                    ...((array) $row),
                    'channels' => $this->jsonArray($row->channels),
                    'delivery_summary' => ($deliveries->get($row->id) ?? collect())->map(fn ($delivery): array => [
                        'channel' => $delivery->channel, 'status' => $delivery->status, 'count' => (int) $delivery->aggregate,
                    ])->values(),
                ])->values(),
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    /** @return array<string,mixed> */
    private function scope(Request $request): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        $academicSessionId = $context->academicSessionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');
        abort_unless(is_string($campusId), 422, 'Campus context is required.');
        abort_unless(is_string($academicSessionId), 422, 'Academic session context is required.');
        $identity = SisPortalIdentity::query()->where('institution_id', $institutionId)
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        $membership = TenantMembership::query()->where('tenant_id', $context->tenantId())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        $studentIds = [];
        $guardianId = null;
        if ($identity?->role_type === 'student' && is_string($identity->student_id)) {
            $studentIds = DB::table('students')->where('id', $identity->student_id)
                ->where('institution_id', $institutionId)->pluck('id')->all();
        } elseif ($identity?->role_type === 'guardian' && is_string($identity->guardian_id)) {
            $guardianId = $identity->guardian_id;
            $studentIds = DB::table('student_guardians as links')->join('students', 'students.id', '=', 'links.student_id')
                ->where('links.guardian_id', $guardianId)->where('students.institution_id', $institutionId)
                ->where('students.status', 'active')->pluck('students.id')->all();
        }
        $portalScoped = $identity !== null;
        $roleKey = $membership instanceof TenantMembership ? Str::lower((string) $membership->role_key) : '';

        return [
            'tenant_id' => $context->tenantId(), 'institution_id' => $institutionId,
            'campus_id' => $campusId, 'academic_session_id' => $academicSessionId,
            'user_id' => (string) $request->user()->getKey(), 'membership_id' => $membership?->getKey(),
            'portal_scoped' => $portalScoped, 'teacher_scoped' => ! $portalScoped && Str::contains($roleKey, 'teacher'),
            'role_scope' => $portalScoped ? $identity->role_type : (Str::contains($roleKey, 'teacher') ? 'teacher' : 'institution'),
            'student_ids' => $studentIds, 'guardian_id' => $guardianId,
        ];
    }

    /** @param array<string,mixed> $scope */
    private function authorizeRead(Request $request, array $scope, string $ability): void
    {
        Gate::forUser($request->user())->authorize($scope['portal_scoped'] ? 'sis.portal.self' : $ability);
    }

    /** @param array<string,mixed> $scope */
    private function courseScope(array $scope): Builder
    {
        $query = DB::table('lms_courses as courses')->where('courses.institution_id', $scope['institution_id'])
            ->where('courses.academic_session_id', $scope['academic_session_id'])
            ->where(fn (Builder $query) => $query->where('courses.campus_id', $scope['campus_id'])->orWhereNull('courses.campus_id'));
        if ($scope['portal_scoped']) {
            return $query->where('courses.status', 'published')->whereExists(function (Builder $query) use ($scope): void {
                $query->selectRaw('1')->from('lms_enrollments as scoped_enrollments')
                    ->whereColumn('scoped_enrollments.lms_course_id', 'courses.id')
                    ->whereIn('scoped_enrollments.student_id', $scope['student_ids'])
                    ->whereIn('scoped_enrollments.status', ['active', 'completed']);
            });
        }
        if ($scope['teacher_scoped']) {
            return $query->where(function (Builder $query) use ($scope): void {
                $query->where('courses.created_by', $scope['user_id'])->orWhereIn('courses.subject_offering_id',
                    DB::table('subject_offerings')->select('id')->where('academic_session_id', $scope['academic_session_id'])
                        ->where('teacher_user_id', $scope['user_id']));
            });
        }

        return $query;
    }

    /** @param array<string,mixed> $scope */
    private function liveSessionScope(array $scope): Builder
    {
        $query = DB::table('live_class_sessions as sessions')->where('sessions.institution_id', $scope['institution_id'])
            ->where('sessions.academic_session_id', $scope['academic_session_id'])
            ->where(fn (Builder $query) => $query->where('sessions.campus_id', $scope['campus_id'])->orWhereNull('sessions.campus_id'));
        if ($scope['portal_scoped']) {
            return $query->where(function (Builder $query) use ($scope): void {
                $query->whereIn('sessions.lms_course_id', $this->courseScope($scope)->select('courses.id'))
                    ->orWhereIn('sessions.academic_section_id', DB::table('enrollments')->select('academic_section_id')
                        ->where('academic_session_id', $scope['academic_session_id'])->whereIn('student_id', $scope['student_ids'])
                        ->where('status', 'active')->whereNull('ended_on'));
            });
        }
        if ($scope['teacher_scoped']) {
            return $query->where(function (Builder $query) use ($scope): void {
                $query->where('sessions.created_by', $scope['user_id'])
                    ->orWhereIn('sessions.lms_course_id', $this->courseScope($scope)->select('courses.id'))
                    ->orWhereIn('sessions.academic_section_id', DB::table('subject_offerings')->select('academic_section_id')
                        ->where('academic_session_id', $scope['academic_session_id'])->where('teacher_user_id', $scope['user_id']));
            });
        }

        return $query;
    }

    /** @param array<string,mixed> $scope */
    private function communicationScope(array $scope): Builder
    {
        $query = DB::table('communication_campaigns as campaigns')->where('campaigns.institution_id', $scope['institution_id'])
            ->where(fn (Builder $query) => $query->where('campaigns.campus_id', $scope['campus_id'])->orWhereNull('campaigns.campus_id'));
        if ($scope['portal_scoped']) {
            return $query->whereExists(function (Builder $query) use ($scope): void {
                $query->selectRaw('1')->from('communication_deliveries as scoped_deliveries')
                    ->whereColumn('scoped_deliveries.communication_campaign_id', 'campaigns.id');
                $this->deliveryRecipientScope($query, $scope, 'scoped_deliveries');
            });
        }
        if ($scope['teacher_scoped']) {
            return $query->where(function (Builder $query) use ($scope): void {
                $query->where('campaigns.requested_by', $scope['user_id'])->orWhere('campaigns.approved_by', $scope['user_id'])
                    ->orWhereExists(function (Builder $query) use ($scope): void {
                        $query->selectRaw('1')->from('communication_deliveries as scoped_deliveries')
                            ->whereColumn('scoped_deliveries.communication_campaign_id', 'campaigns.id')
                            ->where('scoped_deliveries.recipient_type', 'user')->where('scoped_deliveries.recipient_id', $scope['user_id']);
                    });
            });
        }

        return $query;
    }

    /** @param array<string,mixed> $scope */
    private function deliveryScope(Builder $query, array $scope): Builder
    {
        if ($scope['portal_scoped']) {
            return $this->deliveryRecipientScope($query, $scope);
        }
        if ($scope['teacher_scoped']) {
            return $query->where('recipient_type', 'user')->where('recipient_id', $scope['user_id']);
        }

        return $query;
    }

    /** @param array<string,mixed> $scope */
    private function deliveryRecipientScope(Builder $query, array $scope, string $alias = 'communication_deliveries'): Builder
    {
        return $query->where(function (Builder $query) use ($scope, $alias): void {
            $query->where(function (Builder $query) use ($scope, $alias): void {
                $query->where("{$alias}.recipient_type", 'student')->whereIn("{$alias}.recipient_id", $scope['student_ids']);
            });
            if (is_string($scope['guardian_id'])) {
                $query->orWhere(function (Builder $query) use ($scope, $alias): void {
                    $query->where("{$alias}.recipient_type", 'guardian')->where("{$alias}.recipient_id", $scope['guardian_id']);
                });
            }
        });
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'create_course' => 'lms.courses.create', 'publish_course' => 'lms.courses.publish',
            'manage_enrollments' => 'lms.enrollments.manage', 'submit_assignment' => 'lms.submissions.create',
            'grade_submission' => 'lms.gradebook.manage', 'submit_quiz' => 'lms.quiz_attempts.create',
            'schedule_live_class' => 'live_classes.sessions.manage', 'record_live_attendance' => 'live_classes.attendance.ingest',
            'create_campaign' => 'communications.campaigns.create', 'approve_campaign' => 'communications.campaigns.approve',
            'manage_templates' => 'communications.templates.manage', 'publish_templates' => 'communications.templates.publish',
            'manage_providers' => 'communications.providers.manage', 'manage_finance_gateways' => 'finance.gateways.manage',
        ])->mapWithKeys(fn (string $ability, string $key): array => [$key => Gate::forUser($request->user())->allows($ability)])->all();
    }

    /** @return array{page:int,per_page:int,total:int,last_page:int} */
    private function pageMeta(int $page, int $perPage, int $total): array
    {
        return ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'last_page' => max(1, (int) ceil($total / $perPage))];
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

    private function personName(object $row): string
    {
        return trim(implode(' ', array_filter([$row->given_name ?? null, $row->middle_name ?? null, $row->family_name ?? null])));
    }
}
