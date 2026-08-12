<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\IssueLibraryLoan;
use App\Domain\Operations\Actions\ReturnLibraryLoan;
use App\Domain\Operations\Models\LibraryItem;
use App\Domain\Operations\Models\LibraryLoan;
use App\Http\Controllers\Controller;
use App\Http\Requests\IssueLibraryLoanRequest;
use App\Http\Requests\ReturnLibraryLoanRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class LibraryOperationsController extends Controller
{
    public function issue(
        IssueLibraryLoanRequest $request,
        LibraryItem $item,
        IssueLibraryLoan $issue,
    ): JsonResponse {
        $result = $issue->handle($request->user(), $item, $request->validated());

        return response()->json(
            ['data' => $result['loan'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function return(
        ReturnLibraryLoanRequest $request,
        LibraryLoan $loan,
        ReturnLibraryLoan $return,
    ): JsonResponse {
        return response()->json(['data' => $return->handle($request->user(), $loan, $request->validated())]);
    }
}
