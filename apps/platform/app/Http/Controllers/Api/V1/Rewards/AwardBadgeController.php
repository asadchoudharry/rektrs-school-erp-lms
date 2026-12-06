<?php

namespace App\Http\Controllers\Api\V1\Rewards;

use App\Domain\Rewards\Actions\AwardBadge;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AwardBadgeController extends Controller
{
    public function __invoke(Request $request, AwardBadge $action): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $award = $action->handle($actor, $request->only(['student_id', 'badge_definition_id', 'reason']));

        return response()->json(['data' => [
            'type' => 'reward_badge_awards', 'id' => $award->getKey(),
            'attributes' => ['student_id' => $award->student_id, 'badge_definition_id' => $award->badge_definition_id,
                'reason' => $award->reason, 'awarded_at' => $award->awarded_at->toIso8601String()],
        ]], 201);
    }
}
