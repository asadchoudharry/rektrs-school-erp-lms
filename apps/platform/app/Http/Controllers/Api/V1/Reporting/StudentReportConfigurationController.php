<?php

namespace App\Http\Controllers\Api\V1\Reporting;

use App\Contracts\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StudentReportConfigurationController extends Controller
{
    private const REPORT_TYPES = ['report_card', 'marksheet', 'transcript'];

    private const FORMATS = ['pdf', 'xlsx', 'csv'];

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('academic_reports.read');
        $this->session();

        return response()->json(['data' => [
            'report_types' => self::REPORT_TYPES,
            'formats' => self::FORMATS,
            'academic_session_id' => $this->session(),
        ]]);
    }

    public function validateConfiguration(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('academic_reports.export');
        $session = $this->session();
        $validated = $request->validate([
            'report_type' => ['required', Rule::in(self::REPORT_TYPES)],
            'format' => ['required', Rule::in(self::FORMATS)],
            'academic_session_id' => ['required', 'uuid', Rule::in([$session])],
        ]);

        return response()->json(['data' => [
            'report_type' => $validated['report_type'],
            'format' => $validated['format'],
            'academic_session_id' => $session,
        ]]);
    }

    private function session(): string
    {
        $context = app(TenantContext::class);
        $session = $context->academicSessionId();
        abort_unless(is_string($context->institutionId()) && is_string($context->campusId()) && is_string($session), 422, 'School context is required.');

        return $session;
    }
}
