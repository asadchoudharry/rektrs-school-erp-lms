<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Domain\Mobile\Actions\CreateMobileBootstrap;
use App\Domain\Mobile\Actions\CreateMobileDeepLinkHandoff;
use App\Domain\Mobile\Actions\QueueMobileCommandBatch;
use App\Domain\Mobile\Actions\QueueMobileBackgroundJob;
use App\Domain\Mobile\Actions\RecordMobileSyncCheckpoint;
use App\Domain\Mobile\Actions\RecordMobileReleaseArtifact;
use App\Domain\Mobile\Actions\RegisterMobileInstallation;
use App\Domain\Mobile\Actions\RegisterMobileMediaUpload;
use App\Domain\Mobile\Actions\RegisterMobilePushSubscription;
use App\Domain\Mobile\Actions\RevokeMobileInstallation;
use App\Domain\Mobile\Models\MobileDeviceInstallation;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateMobileDeepLinkHandoffRequest;
use App\Http\Requests\MobileBootstrapRequest;
use App\Http\Requests\QueueMobileBackgroundJobRequest;
use App\Http\Requests\QueueMobileCommandBatchRequest;
use App\Http\Requests\RecordMobileReleaseArtifactRequest;
use App\Http\Requests\RecordMobileSyncCheckpointRequest;
use App\Http\Requests\RegisterMobileInstallationRequest;
use App\Http\Requests\RegisterMobileMediaUploadRequest;
use App\Http\Requests\RegisterMobilePushSubscriptionRequest;
use App\Http\Requests\RevokeMobileInstallationRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class MobileOperationsController extends Controller
{
    public function register(
        RegisterMobileInstallationRequest $request,
        RegisterMobileInstallation $register,
    ): JsonResponse {
        $result = $register->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['installation'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function bootstrap(
        MobileBootstrapRequest $request,
        MobileDeviceInstallation $installation,
        CreateMobileBootstrap $create,
    ): JsonResponse {
        return response()->json([
            'data' => $create->handle($request->user(), $installation, $request->validated('role')),
        ]);
    }

    public function pull(
        RecordMobileSyncCheckpointRequest $request,
        MobileDeviceInstallation $installation,
        RecordMobileSyncCheckpoint $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $installation, $request->validated());

        return response()->json(
            ['data' => $result['checkpoint'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function commands(
        QueueMobileCommandBatchRequest $request,
        MobileDeviceInstallation $installation,
        QueueMobileCommandBatch $queue,
    ): JsonResponse {
        $result = $queue->handle($request->user(), $installation, $request->validated());

        return response()->json(
            ['data' => $result['commands'], 'meta' => ['replayed' => $result['replayed']]],
            Response::HTTP_ACCEPTED,
        );
    }

    public function push(
        RegisterMobilePushSubscriptionRequest $request,
        MobileDeviceInstallation $installation,
        RegisterMobilePushSubscription $register,
    ): JsonResponse {
        $result = $register->handle($request->user(), $installation, $request->validated());

        return response()->json(
            ['data' => $result['subscription'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function deepLink(
        CreateMobileDeepLinkHandoffRequest $request,
        MobileDeviceInstallation $installation,
        CreateMobileDeepLinkHandoff $create,
    ): JsonResponse {
        $result = $create->handle($request->user(), $installation, $request->validated());

        return response()->json(
            ['data' => $result['handoff'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function media(
        RegisterMobileMediaUploadRequest $request,
        MobileDeviceInstallation $installation,
        RegisterMobileMediaUpload $register,
    ): JsonResponse {
        $result = $register->handle($request->user(), $installation, $request->validated());

        return response()->json(
            ['data' => $result['upload'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function backgroundJob(
        QueueMobileBackgroundJobRequest $request,
        MobileDeviceInstallation $installation,
        QueueMobileBackgroundJob $queue,
    ): JsonResponse {
        $result = $queue->handle($request->user(), $installation, $request->validated());

        return response()->json(
            ['data' => $result['job'], 'meta' => ['replayed' => $result['replayed']]],
            Response::HTTP_ACCEPTED,
        );
    }

    public function releaseArtifact(
        RecordMobileReleaseArtifactRequest $request,
        RecordMobileReleaseArtifact $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['artifact'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function revoke(
        RevokeMobileInstallationRequest $request,
        MobileDeviceInstallation $installation,
        RevokeMobileInstallation $revoke,
    ): JsonResponse {
        return response()->json(['data' => $revoke->handle($request->user(), $installation)]);
    }
}
