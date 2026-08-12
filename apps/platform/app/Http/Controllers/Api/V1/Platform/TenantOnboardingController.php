<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Onboarding\Actions\ApproveTenantActivation;
use App\Domain\Onboarding\Actions\CreateTenantImportPlan;
use App\Domain\Onboarding\Actions\RecordTenantOnboardingReconciliation;
use App\Domain\Onboarding\Actions\RecordTenantOnboardingStep;
use App\Domain\Onboarding\Actions\RequestTenantActivation;
use App\Domain\Onboarding\Actions\ReviewTenantImportPlan;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class TenantOnboardingController extends Controller
{
    public function step(
        Request $request,
        string $tenant,
        RecordTenantOnboardingStep $action,
    ): JsonResponse {
        $input = $request->validate([
            'step_key' => ['required', Rule::in([
                'organization',
                'region_locale',
                'commercial_contract',
                'owner_identity',
                'academic_setup',
                'import_rehearsal',
                'launch_readiness',
            ])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'template_version' => ['nullable', 'string', 'max:48'],
            'evidence_summary' => ['nullable', 'array', 'max:12'],
            'completed_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $tenant, $input);

        return response()->json(
            ['data' => $result['step'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function importPlan(
        Request $request,
        string $tenant,
        CreateTenantImportPlan $action,
    ): JsonResponse {
        $input = $request->validate([
            'import_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', Rule::in(['smart_school_7_2', 'csv_template', 'manual_setup'])],
            'template_version' => ['required', 'string', 'max:48'],
            'selected_domains' => ['required', 'array', 'min:1', 'max:24'],
            'selected_domains.*' => ['required', 'string', 'max:80', 'distinct'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'mapping_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:0'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);
        $result = $action->handle($request->user(), $tenant, $input);

        return response()->json(
            ['data' => $result['plan'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function reviewImport(
        Request $request,
        string $importPlan,
        ReviewTenantImportPlan $action,
    ): JsonResponse {
        $input = $request->validate([
            'review_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle($request->user(), $importPlan, $input['review_evidence_checksum']),
        ]);
    }

    public function requestActivation(
        Request $request,
        string $tenant,
        RequestTenantActivation $action,
    ): JsonResponse {
        $input = $request->validate([
            'request_key' => ['required', 'string', 'min:16', 'max:180'],
            'readiness_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);
        $result = $action->handle($request->user(), $tenant, $input);

        return response()->json(
            ['data' => $result['request'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function approveActivation(
        Request $request,
        string $activationRequest,
        ApproveTenantActivation $action,
    ): JsonResponse {
        $input = $request->validate([
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json([
            'data' => $action->handle(
                $request->user(),
                $activationRequest,
                $input['approval_evidence_checksum'],
            ),
        ]);
    }

    public function reconcile(
        Request $request,
        RecordTenantOnboardingReconciliation $action,
    ): JsonResponse {
        $input = $request->validate([
            'run_key' => ['required', 'string', 'min:16', 'max:180'],
            'source_system' => ['required', 'string', 'max:80'],
            'source_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'source_row_count' => ['required', 'integer', 'min:1'],
            'target_row_count' => ['required', 'integer', 'min:0'],
            'required_step_count' => ['required', 'integer', 'min:7', 'max:7'],
            'completed_step_count' => ['required', 'integer', 'min:0', 'max:7'],
            'blocking_item_count' => ['required', 'integer', 'min:0'],
            'report_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'reconciled_at' => ['required', 'date'],
        ]);
        $result = $action->handle($request->user(), $input);

        return response()->json(
            ['data' => $result['run'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
