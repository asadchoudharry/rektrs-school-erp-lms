<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Domain\Intelligence\Actions\ActivateInstitutionPack;
use App\Domain\Intelligence\Actions\AuthorizeAiRetrieval;
use App\Domain\Intelligence\Actions\ConfigureAiRuntimePolicy;
use App\Domain\Intelligence\Actions\CreateLearnerRiskSignal;
use App\Domain\Intelligence\Actions\DecideExtensionInstallation;
use App\Domain\Intelligence\Actions\DecideExtensionPackage;
use App\Domain\Intelligence\Actions\IssueVerifiableCredential;
use App\Domain\Intelligence\Actions\PersistMultilingualPromotionSuite;
use App\Domain\Intelligence\Actions\RecordAiEvaluation;
use App\Domain\Intelligence\Actions\RecordAiPromotionSuite;
use App\Domain\Intelligence\Actions\RecordAnalyticsSnapshot;
use App\Domain\Intelligence\Actions\RecordExtensionSecurityScan;
use App\Domain\Intelligence\Actions\RegisterExtensionPackage;
use App\Domain\Intelligence\Actions\RequestExtensionInstallation;
use App\Domain\Intelligence\Actions\ReviewLearnerRiskSignal;
use App\Domain\Intelligence\Actions\RunRoleAssistant;
use App\Domain\Intelligence\Models\AiAssistantProfile;
use App\Domain\Intelligence\Models\AnalyticsMetricDefinition;
use App\Domain\Intelligence\Models\ExtensionInstallation;
use App\Domain\Intelligence\Models\ExtensionPackage;
use App\Domain\Intelligence\Models\LearnerRiskSignal;
use App\Domain\Sis\Models\Student;
use App\Http\Controllers\Controller;
use App\Http\Requests\ActivateInstitutionPackRequest;
use App\Http\Requests\AuthorizeAiRetrievalRequest;
use App\Http\Requests\ConfigureAiRuntimePolicyRequest;
use App\Http\Requests\CreateLearnerRiskSignalRequest;
use App\Http\Requests\DecideExtensionInstallationRequest;
use App\Http\Requests\DecideExtensionPackageRequest;
use App\Http\Requests\IssueVerifiableCredentialRequest;
use App\Http\Requests\RecordAiEvaluationRequest;
use App\Http\Requests\RecordAiPromotionSuiteRequest;
use App\Http\Requests\RecordAnalyticsSnapshotRequest;
use App\Http\Requests\RecordExtensionSecurityScanRequest;
use App\Http\Requests\RegisterExtensionPackageRequest;
use App\Http\Requests\RequestExtensionInstallationRequest;
use App\Http\Requests\ReviewLearnerRiskSignalRequest;
use App\Http\Requests\RunRoleAssistantRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class IntelligenceOperationsController extends Controller
{
    public function snapshot(
        RecordAnalyticsSnapshotRequest $request,
        AnalyticsMetricDefinition $metric,
        RecordAnalyticsSnapshot $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $metric, $request->validated());

        return response()->json(
            ['data' => $result['snapshot'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function signal(
        CreateLearnerRiskSignalRequest $request,
        Student $student,
        CreateLearnerRiskSignal $create,
    ): JsonResponse {
        $result = $create->handle($request->user(), $student, $request->validated());

        return response()->json(
            ['data' => $result['signal'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function reviewSignal(
        ReviewLearnerRiskSignalRequest $request,
        LearnerRiskSignal $signal,
        ReviewLearnerRiskSignal $review,
    ): JsonResponse {
        return response()->json([
            'data' => $review->handle(
                $request->user(),
                $signal,
                $request->validated('decision'),
                $request->validated('reason_code'),
            ),
        ]);
    }

    public function assistant(
        RunRoleAssistantRequest $request,
        AiAssistantProfile $profile,
        RunRoleAssistant $run,
    ): JsonResponse {
        $result = $run->handle($request->user(), $profile, $request->validated());

        return response()->json([
            'data' => $result['run'],
            'included' => $result['response'],
            'meta' => ['replayed' => $result['replayed'], 'human_review_required' => true],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function evaluation(
        RecordAiEvaluationRequest $request,
        AiAssistantProfile $profile,
        RecordAiEvaluation $record,
    ): JsonResponse {
        return response()->json(
            ['data' => $record->handle($request->user(), $profile, $request->validated())],
            Response::HTTP_CREATED,
        );
    }

    public function retrieval(
        AuthorizeAiRetrievalRequest $request,
        AuthorizeAiRetrieval $authorize,
    ): JsonResponse {
        $result = $authorize->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['receipt'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function runtimePolicy(
        ConfigureAiRuntimePolicyRequest $request,
        AiAssistantProfile $profile,
        ConfigureAiRuntimePolicy $configure,
    ): JsonResponse {
        $result = $configure->handle($request->user(), $profile, $request->validated());

        return response()->json(
            ['data' => $result['policy'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function promotionSuite(
        RecordAiPromotionSuiteRequest $request,
        AiAssistantProfile $profile,
        RecordAiPromotionSuite $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $profile, $request->validated());

        return response()->json(
            ['data' => $result['suite'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function executePromotionSuite(
        Request $request,
        AiAssistantProfile $profile,
        PersistMultilingualPromotionSuite $execute,
    ): JsonResponse {
        $input = $request->validate([
            'suite_key' => ['required', 'string', 'min:16', 'max:180'],
        ]);
        $result = $execute->handle($request->user(), $profile, $input['suite_key']);

        return response()->json([
            'data' => $result['suite'],
            'execution' => $result['execution'],
            'meta' => [
                'replayed' => $result['replayed'],
                'promotion_authorized' => false,
                'human_review_required' => true,
            ],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function package(
        RegisterExtensionPackageRequest $request,
        RegisterExtensionPackage $register,
    ): JsonResponse {
        $result = $register->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['package'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function decidePackage(
        DecideExtensionPackageRequest $request,
        ExtensionPackage $package,
        DecideExtensionPackage $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->handle($request->user(), $package, $request->validated('decision')),
        ]);
    }

    public function securityScan(
        RecordExtensionSecurityScanRequest $request,
        ExtensionPackage $package,
        RecordExtensionSecurityScan $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $package, $request->validated());

        return response()->json(
            ['data' => $result['scan'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function installation(
        RequestExtensionInstallationRequest $request,
        ExtensionPackage $package,
        RequestExtensionInstallation $install,
    ): JsonResponse {
        $result = $install->handle($request->user(), $package, $request->validated());

        return response()->json(
            ['data' => $result['installation'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function decideInstallation(
        DecideExtensionInstallationRequest $request,
        ExtensionInstallation $installation,
        DecideExtensionInstallation $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->handle($request->user(), $installation, $request->validated('decision')),
        ]);
    }

    public function credential(
        IssueVerifiableCredentialRequest $request,
        IssueVerifiableCredential $issue,
    ): JsonResponse {
        $result = $issue->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['credential'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function packActivation(
        ActivateInstitutionPackRequest $request,
        ExtensionPackage $package,
        ActivateInstitutionPack $activate,
    ): JsonResponse {
        $result = $activate->handle($request->user(), $package, $request->validated());

        return response()->json(
            ['data' => $result['activation'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
