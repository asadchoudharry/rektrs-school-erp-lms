<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Finance\Actions\PostFamilyInvoice;
use App\Domain\Finance\Actions\RecordFamilyPayment;
use App\Domain\Operations\Actions\ManageHostelFees;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HostelFeeController extends Controller
{
    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return $actor;
    }

    public function index(Request $request, ManageHostelFees $fees): JsonResponse
    {
        return response()->json(
            $fees->schedules($this->actor($request))
                ->orderBy('hostel_code')
                ->paginate(25),
        );
    }

    public function configure(Request $request, ManageHostelFees $fees): JsonResponse
    {
        $input = $request->validate([
            'hostel_code' => ['required', 'string', 'max:80'],
            'fee_plan_id' => ['required', 'uuid'],
        ]);

        return response()->json([
            'data' => $fees->configure(
                $this->actor($request),
                $input['hostel_code'],
                $input['fee_plan_id'],
            ),
        ], 201);
    }

    public function bill(
        Request $request,
        string $allocation,
        ManageHostelFees $fees,
        PostFamilyInvoice $post,
    ): JsonResponse {
        $input = $request->validate([
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'issued_on' => ['required', 'date'],
            'due_on' => ['required', 'date', 'after_or_equal:issued_on'],
            'number_sequence_id' => ['required', 'uuid'],
        ]);
        $idempotencyKey = $request->header('Idempotency-Key');

        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            400,
            'A valid Idempotency-Key is required.',
        );

        $result = $fees->bill(
            $this->actor($request),
            $allocation,
            $input['period_key'],
            $input['issued_on'],
            $input['due_on'],
            $input['number_sequence_id'],
            $idempotencyKey,
            $post,
        );

        return response()->json([
            'data' => $result['charge'],
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? 200 : 201);
    }

    public function collect(
        Request $request,
        string $charge,
        ManageHostelFees $fees,
        RecordFamilyPayment $payments,
    ): JsonResponse {
        $input = $request->validate([
            'number_sequence_id' => ['required', 'uuid'],
            'period_key' => ['required', 'regex:/^[0-9A-Z_.-]{4,24}$/'],
            'provider' => ['required', 'string', 'max:48'],
            'provider_reference' => ['nullable', 'string', 'max:160'],
            'channel' => ['required', 'in:cash,bank,card,cheque,gateway,wallet,offline_proof'],
            'currency' => ['required', 'string', 'size:3'],
            'amount_minor' => ['required', 'integer', 'min:1'],
        ]);
        $idempotencyKey = $request->header('Idempotency-Key');

        abort_unless(
            is_string($idempotencyKey)
                && strlen($idempotencyKey) >= 16
                && strlen($idempotencyKey) <= 180,
            400,
            'A valid Idempotency-Key is required.',
        );

        $result = $fees->collect(
            $this->actor($request),
            $charge,
            $input,
            $idempotencyKey,
            $payments,
        );

        return response()->json([
            'data' => $result['payment'],
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? 200 : 201);
    }
}
