<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\DecideTimetableSubstitution;
use App\Domain\AcademicOperations\Actions\RequestTimetableSubstitution;
use App\Domain\AcademicOperations\Models\TimetableEntry;
use App\Domain\AcademicOperations\Models\TimetableSubstitution;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecideTimetableSubstitutionRequest;
use App\Http\Requests\RequestTimetableSubstitutionRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class TimetableSubstitutionController extends Controller
{
    public function store(
        RequestTimetableSubstitutionRequest $request,
        TimetableEntry $entry,
        RequestTimetableSubstitution $action,
    ): JsonResponse {
        $substitution = $action->handle(
            actor: $request->user(),
            entry: $entry,
            input: $request->validated(),
        );

        return response()->json([
            'data' => [
                'type' => 'timetable_substitutions',
                'id' => $substitution->getKey(),
                'attributes' => [
                    'occurs_on' => $substitution->occurs_on->toDateString(),
                    'status' => $substitution->status,
                    'availability_snapshot' => $substitution->availability_snapshot,
                ],
            ],
        ], Response::HTTP_CREATED);
    }

    public function decide(
        DecideTimetableSubstitutionRequest $request,
        TimetableSubstitution $substitution,
        DecideTimetableSubstitution $action,
    ): JsonResponse {
        $substitution = $action->handle(
            actor: $request->user(),
            substitution: $substitution,
            decision: $request->string('decision')->toString(),
            reason: $request->input('decision_reason'),
        );

        return response()->json([
            'data' => [
                'type' => 'timetable_substitutions',
                'id' => $substitution->getKey(),
                'attributes' => ['status' => $substitution->status],
            ],
        ]);
    }
}
