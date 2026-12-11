<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Models\AcademicClass;
use App\Domain\Academics\Models\AcademicProgram;
use App\Domain\Academics\Models\AcademicSection;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\ControlPlane\Models\Campus;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class AcademicStructureController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('academics.structure.read');

        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');

        $campuses = Campus::query()
            ->where('tenant_id', $context->tenantId())
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $campusIds = $campuses->pluck('id');

        $sessions = AcademicSession::query()
            ->where('institution_id', $institutionId)
            ->whereIn('campus_id', $campusIds)
            ->withCount(['enrollments as active_enrollments_count' => fn ($query) => $query->where('status', 'active')->whereNull('ended_on')])
            ->orderByDesc('is_current')
            ->orderByDesc('starts_on')
            ->get();

        $programs = AcademicProgram::query()
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->with(['classes' => fn ($query) => $query
                ->where('status', 'active')
                ->orderBy('sequence')
                ->with(['sections' => fn ($sections) => $sections
                    ->whereIn('campus_id', $campusIds)
                    ->where('status', 'active')
                    ->withCount(['enrollments as active_enrollments_count' => fn ($enrollments) => $enrollments
                        ->where('status', 'active')
                        ->whereNull('ended_on')])
                    ->orderBy('campus_id')
                    ->orderBy('name')])])
            ->orderBy('name')
            ->get();

        $sectionCount = $programs->sum(fn (AcademicProgram $program): int => $program->classes->sum(
            fn (AcademicClass $class): int => $class->sections->count(),
        ));
        $capacity = $programs->sum(fn (AcademicProgram $program): int => $program->classes->sum(
            fn (AcademicClass $class): int => (int) $class->sections->sum('capacity'),
        ));
        $activeEnrollments = $programs->sum(fn (AcademicProgram $program): int => $program->classes->sum(
            fn (AcademicClass $class): int => (int) $class->sections->sum('active_enrollments_count'),
        ));

        // Sequence IDs are setup configuration, not browser-entered numbers.
        // Keep them hidden from roles that cannot enroll a student.
        $numberSequences = Gate::forUser($request->user())->allows('sis.students.enroll')
            ? DB::table('tenant_number_sequences')
                ->where('tenant_id', $context->tenantId())
                ->where('scope_type', 'tenant')
                ->where('scope_id', $context->tenantId())
                ->where('status', 'active')
                ->whereIn('sequence_code', ['STUDENT', 'HOUSEHOLD'])
                ->pluck('id', 'sequence_code')
            : collect();

        return response()->json([
            'data' => [
                'type' => 'academic_structures',
                'id' => $institutionId,
                'attributes' => [
                    'current_campus_id' => $context->campusId(),
                    'campuses' => $campuses->map(fn (Campus $campus): array => [
                        'id' => $campus->getKey(),
                        'code' => (string) $campus->code,
                        'name' => (string) $campus->name,
                    ])->values(),
                    'sessions' => $sessions->map(fn (AcademicSession $session): array => [
                        'id' => $session->getKey(),
                        'campus_id' => $session->campus_id,
                        'code' => (string) $session->code,
                        'name' => (string) $session->name,
                        'starts_on' => $session->starts_on?->toDateString(),
                        'ends_on' => $session->ends_on?->toDateString(),
                        'status' => $session->status,
                        'is_current' => $session->is_current,
                        'active_enrollments' => (int) $session->active_enrollments_count,
                    ])->values(),
                    'programs' => $programs->map(fn (AcademicProgram $program): array => $this->programResource($program))->values(),
                    'number_sequences' => [
                        'student' => $numberSequences->get('STUDENT'),
                        'household' => $numberSequences->get('HOUSEHOLD'),
                    ],
                    'totals' => [
                        'campuses' => $campuses->count(),
                        'sessions' => $sessions->count(),
                        'programs' => $programs->count(),
                        'classes' => $programs->sum(fn (AcademicProgram $program): int => $program->classes->count()),
                        'sections' => $sectionCount,
                        'capacity' => $capacity,
                        'active_enrollments' => $activeEnrollments,
                    ],
                ],
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function programResource(AcademicProgram $program): array
    {
        return [
            'id' => $program->getKey(),
            'code' => (string) $program->code,
            'name' => (string) $program->name,
            'kind' => (string) $program->kind,
            'classes' => $program->classes->map(fn (AcademicClass $class): array => $this->classResource($class))->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function classResource(AcademicClass $class): array
    {
        return [
            'id' => $class->getKey(),
            'code' => (string) $class->code,
            'name' => (string) $class->name,
            'sequence' => (int) $class->sequence,
            'sections' => $class->sections->map(fn (AcademicSection $section): array => $this->sectionResource($section))->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function sectionResource(AcademicSection $section): array
    {
        return [
            'id' => $section->getKey(),
            'campus_id' => $section->campus_id,
            'code' => (string) $section->code,
            'name' => (string) $section->name,
            'capacity' => $section->capacity === null ? null : (int) $section->capacity,
            'active_enrollments' => (int) $section->active_enrollments_count,
        ];
    }
}
