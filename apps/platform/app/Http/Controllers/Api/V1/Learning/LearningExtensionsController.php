<?php

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learning\Actions\ApproveLmsInteroperabilityPackage;
use App\Domain\Learning\Actions\ImportLmsInteroperabilityPackage;
use App\Domain\Learning\Actions\IngestLmsXapiStatement;
use App\Domain\Learning\Actions\IssueLearningCertificate;
use App\Domain\Learning\Actions\ModerateLearningDiscussionPost;
use App\Domain\Learning\Actions\QueueLearningRealtimeEvent;
use App\Domain\Learning\Actions\RecordLtiLaunch;
use App\Domain\Learning\Models\LearningCertificateTemplate;
use App\Domain\Learning\Models\LmsCourse;
use App\Domain\Learning\Models\LmsInteroperabilityPackage;
use App\Domain\Learning\Models\LmsLtiToolRegistration;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideLmsInteroperabilityPackageRequest;
use App\Http\Requests\ImportLmsInteroperabilityPackageRequest;
use App\Http\Requests\IngestLmsXapiStatementRequest;
use App\Http\Requests\IssueLearningCertificateRequest;
use App\Http\Requests\ModerateLearningDiscussionPostRequest;
use App\Http\Requests\QueueLearningRealtimeEventRequest;
use App\Http\Requests\RecordLtiLaunchRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class LearningExtensionsController extends Controller
{
    public function importPackage(
        ImportLmsInteroperabilityPackageRequest $request,
        LmsCourse $course,
        ImportLmsInteroperabilityPackage $import,
    ): JsonResponse {
        $result = $import->handle($request->user(), $course, $request->validated());

        return response()->json(
            ['data' => $result['package'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_ACCEPTED,
        );
    }

    public function decidePackage(
        DecideLmsInteroperabilityPackageRequest $request,
        LmsInteroperabilityPackage $package,
        ApproveLmsInteroperabilityPackage $approve,
    ): JsonResponse {
        return response()->json([
            'data' => $approve->handle($request->user(), $package, $request->validated('decision')),
        ]);
    }

    public function ingestXapi(
        IngestLmsXapiStatementRequest $request,
        IngestLmsXapiStatement $ingest,
    ): JsonResponse
    {
        $result = $ingest->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['statement'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function launchLti(
        RecordLtiLaunchRequest $request,
        LmsLtiToolRegistration $tool,
        LmsCourse $course,
        RecordLtiLaunch $launch,
    ): JsonResponse {
        $result = $launch->handle($request->user(), $tool, $course, $request->validated());

        return response()->json(
            ['data' => $result['launch'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function moderateDiscussion(
        ModerateLearningDiscussionPostRequest $request,
        string $post,
        ModerateLearningDiscussionPost $moderate,
    ): JsonResponse {
        return response()->json([
            'data' => $moderate->handle($request->user(), $post, $request->validated()),
        ]);
    }

    public function issueCertificate(
        IssueLearningCertificateRequest $request,
        LearningCertificateTemplate $template,
        LmsCourse $course,
        IssueLearningCertificate $issue,
    ): JsonResponse {
        $result = $issue->handle($request->user(), $template, $course, $request->validated());

        return response()->json(
            ['data' => $result['issuance'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_ACCEPTED,
        );
    }

    public function realtime(
        QueueLearningRealtimeEventRequest $request,
        QueueLearningRealtimeEvent $queue,
    ): JsonResponse
    {
        $result = $queue->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['event'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_ACCEPTED,
        );
    }
}
