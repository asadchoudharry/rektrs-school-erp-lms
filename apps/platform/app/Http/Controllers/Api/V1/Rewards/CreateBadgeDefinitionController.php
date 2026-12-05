<?php

namespace App\Http\Controllers\Api\V1\Rewards;

use App\Domain\Rewards\Actions\CreateBadgeDefinition;
use App\Http\Controllers\Controller;
use App\Http\Resources\RewardBadgeDefinitionResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CreateBadgeDefinitionController extends Controller
{
    public function __invoke(Request $request, CreateBadgeDefinition $action): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return (new RewardBadgeDefinitionResource($action->handle($actor, $request->only(['name', 'icon', 'criteria']))))
            ->response()->setStatusCode(201);
    }
}
