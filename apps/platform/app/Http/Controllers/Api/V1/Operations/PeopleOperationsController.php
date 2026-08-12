<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\DecidePayrollRun;
use App\Domain\Operations\Actions\PreparePayrollRun;
use App\Domain\Operations\Actions\RegisterEmployee;
use App\Domain\Operations\Actions\TransitionEmploymentLifecycle;
use App\Domain\Operations\Models\Employee;
use App\Domain\Operations\Models\PayrollPeriod;
use App\Domain\Operations\Models\PayrollRun;
use App\Http\Controllers\Controller;
use App\Http\Requests\DecidePayrollRunRequest;
use App\Http\Requests\PreparePayrollRunRequest;
use App\Http\Requests\RegisterEmployeeRequest;
use App\Http\Requests\TransitionEmploymentLifecycleRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class PeopleOperationsController extends Controller
{
    public function employee(RegisterEmployeeRequest $request, RegisterEmployee $register): JsonResponse
    {
        $result = $register->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['employee'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function preparePayroll(
        PreparePayrollRunRequest $request,
        PayrollPeriod $period,
        PreparePayrollRun $prepare,
    ): JsonResponse {
        $result = $prepare->handle($request->user(), $period, $request->validated());

        return response()->json(
            ['data' => $result['run'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function transitionEmployee(
        TransitionEmploymentLifecycleRequest $request,
        Employee $employee,
        TransitionEmploymentLifecycle $transition,
    ): JsonResponse {
        $result = $transition->handle($request->user(), $employee, $request->validated());

        return response()->json(['data' => $result['employee'], 'meta' => ['replayed' => $result['replayed']]]);
    }

    public function decidePayroll(
        DecidePayrollRunRequest $request,
        PayrollRun $run,
        DecidePayrollRun $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->handle($request->user(), $run, $request->validated('decision')),
        ]);
    }
}
