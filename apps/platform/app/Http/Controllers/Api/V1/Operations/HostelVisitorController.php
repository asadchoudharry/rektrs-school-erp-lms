<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\ManageHostelVisitors;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class HostelVisitorController extends Controller
{
    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return $actor;
    }

    public function index(Request $request, ManageHostelVisitors $visitors): JsonResponse
    {
        $query = $visitors->visitors($this->actor($request));
        $input = $request->validate([
            'hostel_allocation_id' => ['sometimes', 'uuid'],
            'status' => ['sometimes', Rule::in(['expected', 'checked_in', 'checked_out', 'cancelled'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        foreach (['hostel_allocation_id', 'status'] as $filter) {
            if (isset($input[$filter])) {
                $query->where($filter, $input[$filter]);
            }
        }

        return response()->json($query->orderByDesc('expected_at')->orderBy('id')->paginate((int) ($input['per_page'] ?? 25)));
    }

    public function show(Request $request, string $visitor, ManageHostelVisitors $visitors): JsonResponse
    {
        $record = $visitors->visitors($this->actor($request))->findOrFail($visitor);

        return response()->json(['data' => $record->makeVisible(['visitor_name', 'contact_number', 'purpose'])]);
    }

    public function store(Request $request, ManageHostelVisitors $visitors): JsonResponse
    {
        $actor = $this->actor($request);
        $input = $request->validate([
            'hostel_allocation_id' => ['required', 'uuid'],
            'visit_key' => ['required', 'string', 'min:16', 'max:180'],
            'visitor_name' => ['required', 'string', 'max:160'],
            'contact_number' => ['nullable', 'string', 'max:32'],
            'purpose' => ['required', 'string', 'max:240'],
            'expected_at' => ['required', 'date'],
            'retention_expires_at' => ['required', 'date', 'after:expected_at', 'after:now'],
        ]);
        $result = $visitors->register($actor, $input);

        return response()->json(['data' => $result['visitor'], 'meta' => ['replayed' => $result['replayed']]], $result['replayed'] ? 200 : 201);
    }

    public function transition(Request $request, string $visitor, ManageHostelVisitors $visitors): JsonResponse
    {
        $input = $request->validate([
            'to_status' => ['required', Rule::in(['checked_in', 'checked_out', 'cancelled'])],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]);

        return response()->json(['data' => $visitors->transition($this->actor($request), $visitor, $input['to_status'], $input['evidence_checksum'])]);
    }
}
