<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\RecordAssessmentExtensionEvidence;
use App\Domain\AcademicOperations\Models\AssessmentExtension;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordAssessmentExtensionEvidenceRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AssessmentExtensionEvidenceController extends Controller
{
    public function __invoke(
        RecordAssessmentExtensionEvidenceRequest $request,
        AssessmentExtension $extension,
        RecordAssessmentExtensionEvidence $action,
    ): JsonResponse {
        $recordId = $action->handle(
            actor: $request->user(),
            extension: $extension,
            input: $request->validated(),
        );

        return response()->json([
            'data' => [
                'type' => 'assessment_extension_evidence',
                'id' => $recordId,
                'attributes' => ['extension_type' => $extension->extension_type],
            ],
        ], Response::HTTP_CREATED);
    }
}
