<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AcademicOperationsQueryController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('academic_operations.overview.read');
        $scope = $this->scope($request);
        $date = validator($request->query(), ['date' => ['nullable', 'date']])
            ->validate()['date'] ?? now()->toDateString();

        $registers = $this->teacherAttendanceScope(
            DB::table('attendance_registers as registers')
                ->where('registers.institution_id', $scope['institution_id'])
                ->where('registers.campus_id', $scope['campus_id'])
                ->where('registers.academic_session_id', $scope['academic_session_id'])
                ->whereDate('registers.attendance_on', $date),
            $scope,
            'registers',
        );
        $attendance = (clone $registers)->selectRaw(
            'COALESCE(SUM(present_count), 0) as present, COALESCE(SUM(absent_count), 0) as absent, '.
            'COALESCE(SUM(late_count), 0) as late, COALESCE(SUM(excused_count), 0) as excused',
        )->first();
        $timetable = $this->teacherTimetableScope(
            DB::table('timetable_entries as entries')
                ->where('entries.institution_id', $scope['institution_id'])
                ->where('entries.campus_id', $scope['campus_id'])
                ->where('entries.academic_session_id', $scope['academic_session_id'])
                ->where('entries.status', '!=', 'cancelled'),
            $scope,
            'entries',
        );
        $entryIds = (clone $timetable)->select('entries.id');
        $exams = $this->teacherExamScope(
            DB::table('exams as exams')
                ->where('exams.institution_id', $scope['institution_id'])
                ->where('exams.campus_id', $scope['campus_id'])
                ->where('exams.academic_session_id', $scope['academic_session_id']),
            $scope,
            'exams',
        );

        return response()->json(['data' => [
            'type' => 'academic_operations_overviews',
            'id' => $scope['institution_id'],
            'attributes' => [
                'role_scope' => $scope['teacher_scoped'] ? 'teacher' : 'institution',
                'as_of_date' => $date,
                'attendance' => [
                    'present' => (int) ($attendance->present ?? 0),
                    'absent' => (int) ($attendance->absent ?? 0),
                    'late' => (int) ($attendance->late ?? 0),
                    'excused' => (int) ($attendance->excused ?? 0),
                    'registers' => (clone $registers)->count(),
                ],
                'timetable' => [
                    'entries' => (clone $timetable)->count(),
                    'open_conflicts' => DB::table('timetable_conflicts')
                        ->whereIn('timetable_entry_id', $entryIds)->where('status', 'open')->count(),
                    'pending_substitutions' => DB::table('timetable_substitutions')
                        ->whereIn('timetable_entry_id', (clone $entryIds))->where('status', 'proposed')->count(),
                ],
                'exams' => [
                    'total' => (clone $exams)->count(),
                    'awaiting_marks' => (clone $exams)->whereIn('exams.status', ['draft', 'scheduled', 'marks_entry'])->count(),
                    'awaiting_approval' => (clone $exams)->whereIn('exams.status', ['moderation', 'locked'])->count(),
                    'published' => (clone $exams)->where('exams.status', 'published')->count(),
                ],
                'reports' => [
                    'queued_or_rendering' => $this->reportJobs($scope)->whereIn('status', ['queued', 'rendering', 'retrying'])->count(),
                    'ready' => $this->reportJobs($scope)->where('status', 'ready')->count(),
                ],
                'capabilities' => $this->capabilities($request),
            ],
        ]]);
    }

    public function attendance(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('attendance.registers.read');
        $scope = $this->scope($request);
        $validated = validator($request->query(), [
            'date' => ['nullable', 'date'],
            'academic_section_id' => ['nullable', 'uuid'],
            'scope' => ['nullable', Rule::in(['daily', 'period', 'subject'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $date = $validated['date'] ?? now()->toDateString();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);

        $query = DB::table('attendance_registers as registers')
            ->join('academic_sections as sections', 'sections.id', '=', 'registers.academic_section_id')
            ->join('academic_classes as classes', 'classes.id', '=', 'sections.academic_class_id')
            ->where('registers.institution_id', $scope['institution_id'])
            ->where('registers.campus_id', $scope['campus_id'])
            ->where('registers.academic_session_id', $scope['academic_session_id'])
            ->whereDate('registers.attendance_on', $date);
        if (isset($validated['academic_section_id'])) {
            $query->where('registers.academic_section_id', $validated['academic_section_id']);
        }
        if (isset($validated['scope'])) {
            $query->where('registers.scope', $validated['scope']);
        }
        $query = $this->teacherAttendanceScope($query, $scope, 'registers');
        $total = (clone $query)->count();
        $registers = $query->select([
            'registers.id', 'registers.academic_section_id', 'registers.subject_offering_id',
            'registers.timetable_entry_id', 'registers.attendance_on', 'registers.scope',
            'registers.status', 'registers.present_count', 'registers.absent_count',
            'registers.late_count', 'registers.excused_count', 'registers.submitted_at',
            'sections.code as section_code', 'sections.name as section_name',
            'classes.code as class_code', 'classes.name as class_name',
        ])->orderByDesc('registers.attendance_on')->orderBy('classes.sequence')
            ->orderBy('sections.name')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $registerIds = $registers->pluck('id');
        $entries = $registerIds->isEmpty() ? collect() : DB::table('attendance_entries as entries')
            ->join('enrollments', 'enrollments.id', '=', 'entries.enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->whereIn('entries.attendance_register_id', $registerIds)
            ->select([
                'entries.id', 'entries.attendance_register_id', 'entries.enrollment_id', 'entries.status',
                'entries.source', 'entries.late_minutes', 'entries.reason', 'entries.recorded_at',
                'enrollments.roll_number', 'students.student_number', 'students.given_name',
                'students.middle_name', 'students.family_name',
            ])->orderBy('enrollments.roll_number')->get()->groupBy('attendance_register_id');

        $sectionQuery = DB::table('academic_sections as sections')
            ->join('academic_classes as classes', 'classes.id', '=', 'sections.academic_class_id')
            ->where('sections.campus_id', $scope['campus_id'])->where('sections.status', 'active');
        if ($scope['teacher_scoped']) {
            $sectionQuery->whereIn('sections.id', DB::table('subject_offerings')
                ->select('academic_section_id')
                ->where('academic_session_id', $scope['academic_session_id'])
                ->where('teacher_user_id', $request->user()->getKey()));
        }
        $sections = $sectionQuery->select([
            'sections.id', 'sections.code', 'sections.name', 'classes.code as class_code', 'classes.name as class_name',
        ])->orderBy('classes.sequence')->orderBy('sections.name')->get();
        $selectedSectionId = $validated['academic_section_id'] ?? $sections->first()?->id;
        $roster = collect();
        if (is_string($selectedSectionId)) {
            $this->authorizeTeacherSection($scope, $request, $selectedSectionId);
            $roster = DB::table('enrollments')
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->where('enrollments.academic_session_id', $scope['academic_session_id'])
                ->where('enrollments.academic_section_id', $selectedSectionId)
                ->where('enrollments.status', 'active')->whereNull('enrollments.ended_on')
                ->select([
                    'enrollments.id as enrollment_id', 'enrollments.roll_number', 'students.id as student_id',
                    'students.student_number', 'students.given_name', 'students.middle_name', 'students.family_name',
                ])->orderBy('enrollments.roll_number')->limit(2000)->get();
        }

        $correctionQuery = DB::table('attendance_corrections as corrections')
            ->join('attendance_entries as entries', 'entries.id', '=', 'corrections.attendance_entry_id')
            ->join('attendance_registers as registers', 'registers.id', '=', 'entries.attendance_register_id')
            ->join('enrollments', 'enrollments.id', '=', 'entries.enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('registers.institution_id', $scope['institution_id'])
            ->where('registers.campus_id', $scope['campus_id'])
            ->where('registers.academic_session_id', $scope['academic_session_id']);
        $correctionQuery = $this->teacherAttendanceScope($correctionQuery, $scope, 'registers');

        $staffRegisterQuery = DB::table('staff_attendance_registers')
            ->where('institution_id', $scope['institution_id'])->where('campus_id', $scope['campus_id'])
            ->whereDate('attendance_on', $date);
        if ($scope['teacher_scoped']) {
            $staffRegisterQuery->whereIn('id', DB::table('staff_attendance_entries')
                ->select('staff_attendance_register_id')->where('tenant_membership_id', $scope['membership_id']));
        }
        $staffRegister = $staffRegisterQuery->orderByDesc('submitted_at')->orderByDesc('id')->first();
        $staffEntries = collect();
        if ($staffRegister !== null) {
            $staffEntriesQuery = DB::table('staff_attendance_entries as entries')
                ->join('tenant_memberships as memberships', 'memberships.id', '=', 'entries.tenant_membership_id')
                ->join('users', 'users.id', '=', 'memberships.user_id')
                ->where('entries.staff_attendance_register_id', $staffRegister->id);
            if ($scope['teacher_scoped']) {
                $staffEntriesQuery->where('entries.tenant_membership_id', $scope['membership_id']);
            }
            $staffEntries = $staffEntriesQuery->select([
                'entries.id', 'entries.tenant_membership_id', 'entries.status', 'entries.source',
                'entries.recorded_at', 'memberships.role_key', 'users.name',
            ])->orderBy('users.name')->limit($scope['teacher_scoped'] ? 1 : 500)->get();
        }

        return response()->json([
            'data' => [
                'type' => 'academic_attendance_views',
                'id' => $scope['campus_id'].':'.$date,
                'attributes' => [
                    'role_scope' => $scope['teacher_scoped'] ? 'teacher' : 'institution',
                    'date' => $date,
                    'sections' => $sections,
                    'selected_section_id' => $selectedSectionId,
                    'roster' => $roster->map(fn ($row): array => [...((array) $row), 'name' => $this->personName($row)])->values(),
                    'registers' => $registers->map(fn ($register): array => [
                        ...((array) $register),
                        'entries' => ($entries->get($register->id) ?? collect())->map(fn ($entry): array => [
                            ...((array) $entry), 'name' => $this->personName($entry),
                        ])->values(),
                    ])->values(),
                    'corrections' => $correctionQuery->select([
                        'corrections.id', 'corrections.attendance_entry_id', 'corrections.from_status',
                        'corrections.to_status', 'corrections.reason', 'corrections.status',
                        'corrections.created_at as requested_at', 'students.student_number',
                        'students.given_name', 'students.middle_name', 'students.family_name',
                    ])->orderByRaw("CASE WHEN corrections.status = 'pending' THEN 0 ELSE 1 END")
                        ->orderByDesc('corrections.created_at')->limit(100)->get()
                        ->map(fn ($row): array => [...((array) $row), 'name' => $this->personName($row)])->values(),
                    'staff_register' => $staffRegister === null || ($scope['teacher_scoped'] && $staffEntries->isEmpty()) ? null : [
                        'id' => $staffRegister->id,
                        'status' => $staffRegister->status,
                        'counts' => $scope['teacher_scoped'] ? [
                            'present' => $staffEntries->whereIn('status', ['present', 'remote'])->count(),
                            'absent' => $staffEntries->where('status', 'absent')->count(),
                            'late' => $staffEntries->where('status', 'late')->count(),
                            'leave' => $staffEntries->whereIn('status', ['leave', 'excused'])->count(),
                        ] : [
                            'present' => (int) $staffRegister->present_count,
                            'absent' => (int) $staffRegister->absent_count,
                            'late' => (int) $staffRegister->late_count,
                            'leave' => (int) $staffRegister->leave_count,
                        ],
                        'entries' => $staffEntries,
                    ],
                    'capabilities' => $this->capabilities($request),
                ],
            ],
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    public function timetable(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('timetable.entries.read');
        $scope = $this->scope($request);
        $validated = validator($request->query(), [
            'weekday' => ['nullable', 'integer', 'between:1,7'],
            'academic_section_id' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 100);
        $query = DB::table('timetable_entries as entries')
            ->join('academic_sections as sections', 'sections.id', '=', 'entries.academic_section_id')
            ->join('academic_classes as classes', 'classes.id', '=', 'sections.academic_class_id')
            ->leftJoin('subject_offerings as offerings', 'offerings.id', '=', 'entries.subject_offering_id')
            ->leftJoin('subjects', 'subjects.id', '=', 'offerings.subject_id')
            ->leftJoin('tenant_memberships as memberships', 'memberships.id', '=', 'entries.teacher_membership_id')
            ->leftJoin('users as teachers', 'teachers.id', '=', 'memberships.user_id')
            ->where('entries.tenant_id', $scope['tenant_id'])
            ->where('entries.institution_id', $scope['institution_id'])
            ->where('entries.campus_id', $scope['campus_id'])
            ->where('entries.academic_session_id', $scope['academic_session_id']);
        if (isset($validated['weekday'])) {
            $query->where('entries.weekday', $validated['weekday']);
        }
        if (isset($validated['academic_section_id'])) {
            $query->where('entries.academic_section_id', $validated['academic_section_id']);
        }
        $query = $this->teacherTimetableScope($query, $scope, 'entries');
        $total = (clone $query)->count();
        $entries = $query->select([
            'entries.id', 'entries.academic_section_id', 'entries.subject_offering_id',
            'entries.teacher_membership_id', 'entries.room_code', 'entries.weekday',
            'entries.starts_at', 'entries.ends_at', 'entries.status', 'entries.version',
            'sections.code as section_code', 'sections.name as section_name',
            'classes.code as class_code', 'classes.name as class_name',
            'subjects.code as subject_code', 'subjects.name as subject_name', 'teachers.name as teacher_name',
        ])->orderBy('entries.weekday')->orderBy('entries.starts_at')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $entryIds = $entries->pluck('id');
        $conflicts = $entryIds->isEmpty() ? collect() : DB::table('timetable_conflicts')
            ->where('tenant_id', $scope['tenant_id'])
            ->whereIn('timetable_entry_id', $entryIds)
            ->select(['id', 'timetable_entry_id', 'conflicting_entry_id', 'conflict_type', 'severity', 'status', 'details'])
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")->orderByDesc('created_at')->get();
        $substitutions = $entryIds->isEmpty() ? collect() : DB::table('timetable_substitutions as substitutions')
            ->leftJoin('tenant_memberships as replacements', 'replacements.id', '=', 'substitutions.replacement_teacher_membership_id')
            ->leftJoin('users as replacement_users', 'replacement_users.id', '=', 'replacements.user_id')
            ->where('substitutions.tenant_id', $scope['tenant_id'])
            ->whereIn('substitutions.timetable_entry_id', $entryIds)
            ->select([
                'substitutions.id', 'substitutions.timetable_entry_id', 'substitutions.occurs_on',
                'substitutions.original_teacher_membership_id', 'substitutions.replacement_teacher_membership_id',
                'substitutions.status', 'substitutions.reason', 'substitutions.created_at as requested_at',
                'replacement_users.name as replacement_teacher_name',
            ])->orderByRaw("CASE WHEN substitutions.status = 'proposed' THEN 0 ELSE 1 END")
            ->orderBy('substitutions.occurs_on')->get();

        $offeringQuery = DB::table('subject_offerings as offerings')
            ->join('subjects', 'subjects.id', '=', 'offerings.subject_id')
            ->join('academic_sections as sections', 'sections.id', '=', 'offerings.academic_section_id')
            ->join('academic_classes as classes', 'classes.id', '=', 'sections.academic_class_id')
            ->where('offerings.tenant_id', $scope['tenant_id'])
            ->where('offerings.academic_session_id', $scope['academic_session_id'])
            ->where('sections.campus_id', $scope['campus_id'])->where('offerings.status', 'active');
        if ($scope['teacher_scoped']) {
            $offeringQuery->where('offerings.teacher_user_id', $request->user()->getKey());
        }
        $offerings = $offeringQuery->select([
            'offerings.id', 'offerings.academic_section_id', 'offerings.teacher_user_id',
            'subjects.code as subject_code', 'subjects.name as subject_name',
            'sections.code as section_code', 'sections.name as section_name', 'classes.name as class_name',
        ])->orderBy('classes.sequence')->orderBy('sections.name')->orderBy('subjects.name')->get();

        return response()->json([
            'data' => [
                'type' => 'academic_timetable_views',
                'id' => $scope['campus_id'].':'.$scope['academic_session_id'],
                'attributes' => [
                    'role_scope' => $scope['teacher_scoped'] ? 'teacher' : 'institution',
                    'entries' => $entries,
                    'conflicts' => $conflicts,
                    'substitutions' => $substitutions,
                    'offerings' => $offerings,
                    'capabilities' => $this->capabilities($request),
                ],
            ],
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    public function exams(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('exams.read');
        $scope = $this->scope($request);
        $validated = validator($request->query(), [
            'status' => ['nullable', 'string', 'max:24'],
            'assessment_id' => ['nullable', 'uuid'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $query = DB::table('exams as exams')
            ->where('exams.tenant_id', $scope['tenant_id'])
            ->where('exams.institution_id', $scope['institution_id'])
            ->where('exams.campus_id', $scope['campus_id'])
            ->where('exams.academic_session_id', $scope['academic_session_id']);
        if (isset($validated['status'])) {
            $query->where('exams.status', $validated['status']);
        }
        $query = $this->teacherExamScope($query, $scope, 'exams');
        $total = (clone $query)->count();
        $exams = $query->select([
            'exams.id', 'exams.name', 'exams.code', 'exams.exam_type', 'exams.board_code',
            'exams.status', 'exams.starts_on', 'exams.ends_on', 'exams.setup_version',
            'exams.marks_locked_at', 'exams.approved_at', 'exams.published_at',
        ])->orderByDesc('exams.starts_on')->offset(($page - 1) * $perPage)->limit($perPage)->get();
        $examIds = $exams->pluck('id');

        $assessmentQuery = DB::table('exam_assessments as assessments')
            ->join('academic_sections as sections', 'sections.id', '=', 'assessments.academic_section_id')
            ->join('academic_classes as classes', 'classes.id', '=', 'sections.academic_class_id')
            ->join('subject_offerings as offerings', 'offerings.id', '=', 'assessments.subject_offering_id')
            ->join('subjects', 'subjects.id', '=', 'offerings.subject_id')
            ->leftJoin('assessment_results as results', 'results.exam_assessment_id', '=', 'assessments.id')
            ->where('assessments.tenant_id', $scope['tenant_id'])
            ->whereIn('assessments.exam_id', $examIds);
        if ($scope['teacher_scoped']) {
            $assessmentQuery->where('offerings.teacher_user_id', $request->user()->getKey());
        }
        $assessments = $assessmentQuery->select([
            'assessments.id', 'assessments.exam_id', 'assessments.academic_section_id',
            'assessments.subject_offering_id', 'assessments.title', 'assessments.maximum_marks_scaled',
            'assessments.pass_marks_scaled', 'assessments.starts_at', 'assessments.ends_at',
            'assessments.room_code', 'assessments.status', 'sections.name as section_name',
            'classes.name as class_name', 'subjects.name as subject_name',
        ])->selectRaw('COUNT(results.id) as result_count')
            ->selectRaw("COUNT(results.id) FILTER (WHERE results.status IN ('entered', 'validated', 'moderated', 'approved', 'published')) as completed_result_count")
            ->groupBy(['assessments.id', 'sections.name', 'classes.name', 'subjects.name'])
            ->orderBy('classes.name')->orderBy('subjects.name')->get();

        $selectedAssessmentId = $validated['assessment_id'] ?? $assessments->first()?->id;
        $roster = collect();
        if (is_string($selectedAssessmentId)) {
            $selected = $assessments->firstWhere('id', $selectedAssessmentId);
            abort_unless($selected !== null, 404, 'Assessment not found in the authorized academic scope.');
            $roster = DB::table('enrollments')
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->leftJoin('assessment_results as results', function ($join) use ($selectedAssessmentId): void {
                    $join->on('results.enrollment_id', '=', 'enrollments.id')
                        ->where('results.exam_assessment_id', $selectedAssessmentId);
                })->where('enrollments.tenant_id', $scope['tenant_id'])
                ->where('enrollments.academic_session_id', $scope['academic_session_id'])
                ->where('enrollments.academic_section_id', $selected->academic_section_id)
                ->where('enrollments.status', 'active')->whereNull('enrollments.ended_on')
                ->select([
                    'enrollments.id as enrollment_id', 'enrollments.roll_number', 'students.student_number',
                    'students.given_name', 'students.middle_name', 'students.family_name',
                    'results.id as result_id', 'results.marks_scaled', 'results.percentage_basis_points',
                    'results.grade_code', 'results.attendance_status', 'results.status', 'results.version',
                ])->orderBy('enrollments.roll_number')->limit(2000)->get()
                ->map(fn ($row): array => [
                    ...((array) $row),
                    'name' => $this->personName($row),
                    'marks' => $row->marks_scaled === null ? null : number_format(((int) $row->marks_scaled) / 100, 2, '.', ''),
                ])->values();
        }
        $publications = $examIds->isEmpty() ? collect() : DB::table('result_publications')
            ->where('tenant_id', $scope['tenant_id'])
            ->whereIn('exam_id', $examIds)
            ->select([
                'id', 'exam_id', 'audience', 'status', 'scheduled_for', 'published_at',
                'delivery_channels', 'requires_acknowledgement',
            ])->orderByDesc('created_at')->get()->map(fn ($publication): array => [
                ...((array) $publication),
                'delivery_channels' => is_string($publication->delivery_channels)
                    ? (json_decode($publication->delivery_channels, true) ?: [])
                    : ($publication->delivery_channels ?? []),
                'requires_acknowledgement' => (bool) $publication->requires_acknowledgement,
            ])->values();

        return response()->json([
            'data' => [
                'type' => 'academic_exam_views',
                'id' => $scope['academic_session_id'],
                'attributes' => [
                    'role_scope' => $scope['teacher_scoped'] ? 'teacher' : 'institution',
                    'exams' => $exams,
                    'assessments' => $assessments->map(fn ($assessment): array => [
                        ...((array) $assessment),
                        'result_count' => (int) $assessment->result_count,
                        'completed_result_count' => (int) $assessment->completed_result_count,
                    ])->values(),
                    'selected_assessment_id' => $selectedAssessmentId,
                    'roster' => $roster,
                    'publications' => $publications,
                    'capabilities' => $this->capabilities($request),
                ],
            ],
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('academic_reports.read');
        $scope = $this->scope($request);
        $validated = validator($request->query(), [
            'status' => ['nullable', 'string', 'max:24'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();
        $page = (int) ($validated['page'] ?? 1);
        $perPage = (int) ($validated['per_page'] ?? 25);
        $query = $this->reportJobs($scope);
        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        $total = (clone $query)->count();
        $jobs = $query->select([
            'id', 'report_type', 'format', 'purpose', 'filters', 'status', 'retention_policy',
            'artifact_checksum', 'artifact_mime', 'artifact_size_bytes', 'expires_at',
            'completed_at', 'failed_at', 'failure_code', 'created_at',
        ])->orderByDesc('created_at')->offset(($page - 1) * $perPage)->limit($perPage)->get()
            ->map(fn ($job): array => [
                ...((array) $job),
                'filters' => is_string($job->filters) ? (json_decode($job->filters, true) ?: []) : ($job->filters ?? []),
                'artifact_size_bytes' => $job->artifact_size_bytes === null ? null : (int) $job->artifact_size_bytes,
                'download_authorized' => $job->status === 'ready'
                    && $job->expires_at !== null && now()->lt($job->expires_at),
            ])->values();

        return response()->json([
            'data' => [
                'type' => 'academic_report_views',
                'id' => $scope['institution_id'],
                'attributes' => [
                    'role_scope' => $scope['teacher_scoped'] ? 'teacher' : 'institution',
                    'jobs' => $jobs,
                    'capabilities' => $this->capabilities($request),
                ],
            ],
            'meta' => $this->pageMeta($page, $perPage, $total),
        ]);
    }

    /** @return array{tenant_id:string,institution_id:string,campus_id:string,academic_session_id:string,membership_id:?string,teacher_scoped:bool,user_id:string} */
    private function scope(Request $request): array
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        $academicSessionId = $context->academicSessionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');
        abort_unless(is_string($campusId), 422, 'Campus context is required.');
        abort_unless(is_string($academicSessionId), 422, 'Academic session context is required.');
        $membership = TenantMembership::query()
            ->where('tenant_id', $context->tenantId())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')->first();
        $roleKey = $membership instanceof TenantMembership ? Str::lower((string) $membership->role_key) : '';

        return [
            'tenant_id' => $context->tenantId(),
            'institution_id' => $institutionId,
            'campus_id' => $campusId,
            'academic_session_id' => $academicSessionId,
            'membership_id' => $membership?->getKey(),
            'teacher_scoped' => Str::contains($roleKey, 'teacher'),
            'user_id' => (string) $request->user()->getKey(),
        ];
    }

    /** @param array<string,mixed> $scope */
    private function teacherAttendanceScope(Builder $query, array $scope, string $alias): Builder
    {
        if (! $scope['teacher_scoped']) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($scope, $alias): void {
            $query->where("{$alias}.submitted_by", $scope['user_id']);
            if (is_string($scope['membership_id'])) {
                $query->orWhereIn("{$alias}.timetable_entry_id", DB::table('timetable_entries')
                    ->select('id')->where('teacher_membership_id', $scope['membership_id']));
            }
            $query->orWhereIn("{$alias}.academic_section_id", DB::table('subject_offerings')
                ->select('academic_section_id')
                ->where('academic_session_id', $scope['academic_session_id'])
                ->where('teacher_user_id', $scope['user_id']));
        });
    }

    /** @param array<string,mixed> $scope */
    private function teacherTimetableScope(Builder $query, array $scope, string $alias): Builder
    {
        if (! $scope['teacher_scoped']) {
            return $query;
        }
        abort_unless(is_string($scope['membership_id']), 403, 'An active teacher membership is required.');

        return $query->where(function (Builder $query) use ($scope, $alias): void {
            $query->where("{$alias}.teacher_membership_id", $scope['membership_id'])
                ->orWhereIn("{$alias}.subject_offering_id", DB::table('subject_offerings')
                    ->select('id')->where('teacher_user_id', $scope['user_id']));
        });
    }

    /** @param array<string,mixed> $scope */
    private function teacherExamScope(Builder $query, array $scope, string $alias): Builder
    {
        if (! $scope['teacher_scoped']) {
            return $query;
        }

        return $query->whereExists(function (Builder $query) use ($scope, $alias): void {
            $query->selectRaw('1')->from('exam_assessments as scoped_assessments')
                ->join('subject_offerings as scoped_offerings', 'scoped_offerings.id', '=', 'scoped_assessments.subject_offering_id')
                ->whereColumn('scoped_assessments.exam_id', "{$alias}.id")
                ->where('scoped_offerings.teacher_user_id', $scope['user_id']);
        });
    }

    /** @param array<string,mixed> $scope */
    private function reportJobs(array $scope): Builder
    {
        $query = DB::table('academic_report_jobs')
            ->where('institution_id', $scope['institution_id'])
            ->where(function (Builder $query) use ($scope): void {
                $query->whereNull('campus_id')->orWhere('campus_id', $scope['campus_id']);
            });
        if ($scope['teacher_scoped']) {
            $query->where('requested_by', $scope['user_id']);
        }

        return $query;
    }

    /** @param array<string,mixed> $scope */
    private function authorizeTeacherSection(array $scope, Request $request, string $sectionId): void
    {
        if (! $scope['teacher_scoped']) {
            return;
        }
        abort_unless(DB::table('subject_offerings')
            ->where('academic_session_id', $scope['academic_session_id'])
            ->where('academic_section_id', $sectionId)
            ->where('teacher_user_id', $request->user()->getKey())->exists(), 403,
            'The selected section is not assigned to this teacher.');
    }

    /** @return array<string,bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'submit_attendance' => 'attendance.registers.submit',
            'request_attendance_correction' => 'attendance.corrections.request',
            'approve_attendance_correction' => 'attendance.corrections.approve',
            'manage_timetable' => 'timetable.entries.manage',
            'request_substitution' => 'timetable.substitutions.request',
            'approve_substitution' => 'timetable.substitutions.approve',
            'create_exam' => 'exams.setup.manage',
            'enter_marks' => 'exams.marks.enter',
            'lock_marks' => 'exams.marks.lock',
            'approve_results' => 'exams.results.approve',
            'publish_results' => 'exams.results.publish',
            'queue_report' => 'academic_reports.export',
        ])->mapWithKeys(fn (string $ability, string $key): array => [
            $key => Gate::forUser($request->user())->allows($ability),
        ])->all();
    }

    /** @return array{page:int,per_page:int,total:int,last_page:int} */
    private function pageMeta(int $page, int $perPage, int $total): array
    {
        return [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    private function personName(object $row): string
    {
        return trim(implode(' ', array_filter([
            $row->given_name ?? null, $row->middle_name ?? null, $row->family_name ?? null,
        ])));
    }
}
