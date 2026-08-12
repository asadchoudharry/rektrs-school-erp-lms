<?php

namespace App\Http\Controllers\Api\V1\AcademicOperations;

use App\Domain\AcademicOperations\Actions\QueueAcademicReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\QueueAcademicReportRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class AcademicReportController extends Controller
{
    public function __invoke(
        QueueAcademicReportRequest $request,
        QueueAcademicReport $queueAcademicReport,
    ): JsonResponse {
        $job = $queueAcademicReport->handle($request->user(), $request->validated());

        return response()->json([
            'data' => [
                'type' => 'academic_report_jobs',
                'id' => $job->getKey(),
                'attributes' => [
                    'report_type' => $job->report_type,
                    'format' => $job->format,
                    'status' => $job->status,
                    'expires_at' => $job->expires_at?->toIso8601String(),
                ],
            ],
        ], Response::HTTP_ACCEPTED);
    }
}
