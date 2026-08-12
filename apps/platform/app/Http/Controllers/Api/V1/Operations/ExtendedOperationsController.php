<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\CreateLibraryReservation;
use App\Domain\Operations\Actions\CreateProcurementRequisition;
use App\Domain\Operations\Actions\CreateRecruitmentApplication;
use App\Domain\Operations\Actions\DecideEmployeeLeaveRequest as DecideEmployeeLeave;
use App\Domain\Operations\Actions\DecideHostelLeaveRequest as DecideHostelLeave;
use App\Domain\Operations\Actions\DecideProcurementRequisition;
use App\Domain\Operations\Actions\PostLibraryFineEntry;
use App\Domain\Operations\Actions\QueuePayrollBankExport;
use App\Domain\Operations\Actions\RecordTransportLocationEvent;
use App\Domain\Operations\Actions\RegisterServiceDeskTicket;
use App\Domain\Operations\Models\EmployeeLeaveRequest;
use App\Domain\Operations\Models\HostelLeaveRequest;
use App\Domain\Operations\Models\LibraryItem;
use App\Domain\Operations\Models\LibraryLoan;
use App\Domain\Operations\Models\PayrollRun;
use App\Domain\Operations\Models\ProcurementRequisition;
use App\Domain\Operations\Models\TransportVehicle;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateLibraryReservationRequest;
use App\Http\Requests\CreateProcurementRequisitionRequest;
use App\Http\Requests\CreateRecruitmentApplicationRequest;
use App\Http\Requests\DecideEmployeeLeaveRequest;
use App\Http\Requests\DecideHostelLeaveRequest;
use App\Http\Requests\DecideProcurementRequisitionRequest;
use App\Http\Requests\PostLibraryFineEntryRequest;
use App\Http\Requests\QueuePayrollBankExportRequest;
use App\Http\Requests\RecordTransportLocationEventRequest;
use App\Http\Requests\RegisterServiceDeskTicketRequest;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class ExtendedOperationsController extends Controller
{
    public function recruitment(
        CreateRecruitmentApplicationRequest $request,
        CreateRecruitmentApplication $create,
    ): JsonResponse {
        $result = $create->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['application'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function decideLeave(
        DecideEmployeeLeaveRequest $request,
        EmployeeLeaveRequest $leave,
        DecideEmployeeLeave $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->handle($request->user(), $leave, $request->validated('decision')),
        ]);
    }

    public function payrollExport(
        QueuePayrollBankExportRequest $request,
        PayrollRun $run,
        QueuePayrollBankExport $queue,
    ): JsonResponse {
        $result = $queue->handle($request->user(), $run, $request->validated());

        return response()->json(
            ['data' => $result['job'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_ACCEPTED,
        );
    }

    public function reservation(
        CreateLibraryReservationRequest $request,
        LibraryItem $item,
        CreateLibraryReservation $create,
    ): JsonResponse {
        $result = $create->handle($request->user(), $item, $request->validated());

        return response()->json(
            ['data' => $result['reservation'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function fine(
        PostLibraryFineEntryRequest $request,
        LibraryLoan $loan,
        PostLibraryFineEntry $post,
    ): JsonResponse {
        $result = $post->handle($request->user(), $loan, $request->validated());

        return response()->json(
            ['data' => $result['entry'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function location(
        RecordTransportLocationEventRequest $request,
        TransportVehicle $vehicle,
        RecordTransportLocationEvent $record,
    ): JsonResponse {
        $result = $record->handle($request->user(), $vehicle, $request->validated());

        return response()->json(
            ['data' => $result['event'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function decideHostelLeave(
        DecideHostelLeaveRequest $request,
        HostelLeaveRequest $leave,
        DecideHostelLeave $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->handle($request->user(), $leave, $request->validated('decision')),
        ]);
    }

    public function requisition(
        CreateProcurementRequisitionRequest $request,
        CreateProcurementRequisition $create,
    ): JsonResponse {
        $result = $create->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['requisition'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }

    public function decideRequisition(
        DecideProcurementRequisitionRequest $request,
        ProcurementRequisition $requisition,
        DecideProcurementRequisition $decide,
    ): JsonResponse {
        return response()->json([
            'data' => $decide->handle($request->user(), $requisition, $request->validated('decision')),
        ]);
    }

    public function ticket(
        RegisterServiceDeskTicketRequest $request,
        RegisterServiceDeskTicket $register,
    ): JsonResponse {
        $result = $register->handle($request->user(), $request->validated());

        return response()->json(
            ['data' => $result['ticket'], 'meta' => ['replayed' => $result['replayed']]],
            $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
