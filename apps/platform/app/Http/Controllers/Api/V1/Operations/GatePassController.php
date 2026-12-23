<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\ManageGatePasses;
use App\Domain\Operations\Models\FrontOfficeVisit;
use App\Http\Controllers\Controller;
use App\Http\Requests\TransitionFrontOfficeVisitRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class GatePassController extends Controller
{
    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return $actor;
    }

    public function index(Request $request, ManageGatePasses $passes): JsonResponse
    {
        $query = $passes->passes($this->actor($request));
        $input = $request->validate([
            'status' => ['sometimes', Rule::in(['expected', 'checked_in', 'checked_out'])],
            'q' => ['sometimes', 'string', 'max:80'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        if (isset($input['status'])) {
            $query->where('status', $input['status']);
        }
        if (isset($input['q'])) {
            $query->whereRaw('strpos(lower(gate_pass_number), lower(?)) > 0', [$input['q']]);
        }

        return response()->json($query->orderByDesc('expected_at')->orderBy('id')
            ->paginate((int) ($input['per_page'] ?? 25))
            ->through(fn (FrontOfficeVisit $visit): array => $passes->document($visit)));
    }

    public function show(Request $request, string $visit, ManageGatePasses $passes): JsonResponse
    {
        return response()->json(['data' => $passes->document($passes->passes($this->actor($request))->findOrFail($visit))]);
    }

    public function transition(TransitionFrontOfficeVisitRequest $request, string $visit, ManageGatePasses $passes): JsonResponse
    {
        $input = $request->validated();
        $result = $passes->transition($this->actor($request), $visit, $input['to_status'], $input['evidence_checksum']);

        return response()->json(['data' => $passes->document($result)]);
    }
}
