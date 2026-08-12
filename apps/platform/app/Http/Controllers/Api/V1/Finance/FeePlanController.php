<?php

namespace App\Http\Controllers\Api\V1\Finance;

use App\Domain\Finance\Actions\PublishFeePlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\PublishFeePlanRequest;
use App\Http\Resources\FeePlanResource;

final class FeePlanController extends Controller
{
    public function __invoke(
        PublishFeePlanRequest $request,
        PublishFeePlan $publish,
    ): FeePlanResource {
        return new FeePlanResource($publish->handle($request->user(), $request->validated()));
    }
}
