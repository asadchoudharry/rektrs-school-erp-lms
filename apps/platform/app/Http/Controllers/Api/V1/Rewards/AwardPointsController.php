<?php

namespace App\Http\Controllers\Api\V1\Rewards;

use App\Domain\Rewards\Actions\AwardPoints;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AwardPointsController extends Controller
{
    public function __invoke(Request $request, AwardPoints $action): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && strlen($key) >= 16 && strlen($key) <= 180, 400, 'A valid Idempotency-Key header is required.');
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $result = $action->handle($actor, $request->only(['student_id', 'points', 'reason']), $key);
        $entry = $result['entry'];

        return response()->json(['data' => [
            'type' => 'reward_point_entries',
            'id' => $entry->getKey(),
            'attributes' => [
                'student_id' => $entry->student_id,
                'academic_session_id' => $entry->academic_session_id,
                'campus_id' => $entry->campus_id,
                'points_delta' => $entry->points_delta,
                'reason' => $entry->reason,
                'created_at' => $entry->created_at->toIso8601String(),
            ],
        ]], $result['replayed'] ? 200 : 201);
    }
}
