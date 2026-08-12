<?php

namespace App\Http\Controllers\Api\V1\Communication;

use App\Domain\Communication\Actions\ScheduleCommunicationCampaign;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateCommunicationCampaignRequest;
use App\Http\Requests\DecideCommunicationCampaignRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class CommunicationCampaignController extends Controller
{
    public function store(
        CreateCommunicationCampaignRequest $request,
        ScheduleCommunicationCampaign $schedule,
    ): JsonResponse {
        return response()->json(
            ['data' => $schedule->create($request->user(), $request->validated())],
            Response::HTTP_CREATED,
        );
    }

    public function decide(
        DecideCommunicationCampaignRequest $request,
        CommunicationCampaign $campaign,
        ScheduleCommunicationCampaign $schedule,
    ): JsonResponse {
        return response()->json([
            'data' => $schedule->decide($request->user(), $campaign, $request->validated('decision')),
        ]);
    }
}
