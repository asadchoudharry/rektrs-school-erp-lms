<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\RegisterFrontOfficeCall;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterFrontOfficeCallRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class FrontOfficeCallController extends Controller
{
    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return $actor;
    }

    public function index(Request $request, RegisterFrontOfficeCall $calls): JsonResponse
    {
        $query = $calls->calls($this->actor($request));
        $input = $request->validate([
            'direction' => ['sometimes', Rule::in(['incoming', 'outgoing'])],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        if (isset($input['direction'])) {
            $query->where('direction', $input['direction']);
        }
        if (isset($input['from'])) {
            $query->where('called_at', '>=', $input['from']);
        }
        if (isset($input['to'])) {
            $query->where('called_at', '<=', $input['to']);
        }

        return response()->json($query->orderByDesc('called_at')->orderBy('id')->paginate((int) ($input['per_page'] ?? 25)));
    }

    public function show(Request $request, string $call, RegisterFrontOfficeCall $calls): JsonResponse
    {
        return response()->json(['data' => $calls->calls($this->actor($request))->findOrFail($call)]);
    }

    public function store(RegisterFrontOfficeCallRequest $request, RegisterFrontOfficeCall $calls): JsonResponse
    {
        $result = $calls->handle($this->actor($request), $request->validated());

        return response()->json(['data' => $result['call'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? 200 : 201);
    }
}
