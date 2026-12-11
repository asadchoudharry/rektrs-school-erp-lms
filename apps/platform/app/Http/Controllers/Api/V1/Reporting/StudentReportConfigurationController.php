<?php

namespace App\Http\Controllers\Api\V1\Reporting;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Reporting\Models\StudentReportConfiguration;
use App\Domain\Reporting\StudentReportConfigurationPolicy;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class StudentReportConfigurationController extends Controller
{
    public function index(Request $request, StudentReportConfigurationPolicy $policy): JsonResponse
    {
        abort_unless($policy->viewAny($request->user()), 403);
        $scope = $this->scope($request);

        return response()->json(['data' => [
            'report_types' => StudentReportConfiguration::REPORT_TYPES,
            'formats' => StudentReportConfiguration::FORMATS,
            'academic_session_id' => $scope['academic_session_id'],
            'configurations' => StudentReportConfiguration::query()->where($scope)
                ->orderBy('report_type')->orderBy('format')->get(['id', 'report_type', 'format']),
        ]]);
    }

    public function validateConfiguration(Request $request, StudentReportConfigurationPolicy $policy): JsonResponse
    {
        abort_unless($policy->create($request->user()), 403);
        $scope = $this->scope($request);

        return response()->json(['data' => $this->selection($request, $scope['academic_session_id'])]);
    }

    public function store(Request $request, StudentReportConfigurationPolicy $policy): JsonResponse
    {
        abort_unless($policy->create($request->user()), 403);
        $scope = $this->scope($request);
        $selection = $this->selection($request, $scope['academic_session_id']);
        $key = [...$scope, 'report_type' => $selection['report_type'], 'format' => $selection['format']];

        return DB::transaction(function () use ($key, $scope): JsonResponse {
            $id = (string) Str::uuid7();
            $inserted = DB::table('student_report_configurations')->insertOrIgnore([
                ...$key, 'id' => $id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $record = StudentReportConfiguration::query()->where($key)->firstOrFail();
            if ($inserted === 1) {
                AuditEvent::query()->create([
                    'tenant_id' => $scope['tenant_id'],
                    'actor_id' => $scope['requested_by'],
                    'action' => 'student_report_configuration.created',
                    'aggregate_type' => 'student_report_configuration',
                    'aggregate_id' => $id,
                    'after' => ['report_type' => $key['report_type'], 'format' => $key['format']],
                    'occurred_at' => now(),
                ]);
            }

            return response()->json(['data' => $record->only(['id', 'report_type', 'format', 'academic_session_id']), 'meta' => ['replayed' => $inserted === 0]], $inserted === 1 ? 201 : 200);
        }, attempts: 3);
    }

    /** @return array<string, string> */
    private function selection(Request $request, string $session): array
    {
        $validated = $request->validate([
            'report_type' => ['required', 'string', Rule::in(StudentReportConfiguration::REPORT_TYPES)],
            'format' => ['required', 'string', Rule::in(StudentReportConfiguration::FORMATS)],
            'academic_session_id' => ['required', 'uuid', Rule::in([$session])],
        ]);

        return [
            'report_type' => (string) $validated['report_type'],
            'format' => (string) $validated['format'],
            'academic_session_id' => $session,
        ];
    }

    /** @return array{tenant_id: string, institution_id: string, campus_id: string, academic_session_id: string, requested_by: string} */
    private function scope(Request $request): array
    {
        $context = app(TenantContext::class);
        $institution = $context->institutionId();
        $campus = $context->campusId();
        $session = $context->academicSessionId();
        abort_unless(is_string($institution) && Str::isUuid($institution) && is_string($campus) && Str::isUuid($campus) && is_string($session) && Str::isUuid($session), 422, 'School context is required.');
        $scope = [
            'tenant_id' => $context->tenantId(),
            'institution_id' => $institution,
            'campus_id' => $campus,
        ];
        abort_unless(DB::table('academic_sessions')->where($scope)->where('id', $session)->where('status', 'active')->exists(), 422, 'Active academic session is required.');

        return [...$scope, 'academic_session_id' => $session, 'requested_by' => (string) $request->user()->getKey()];
    }
}
