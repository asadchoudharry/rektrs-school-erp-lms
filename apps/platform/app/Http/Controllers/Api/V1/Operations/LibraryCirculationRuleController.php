<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\ManageLibraryCirculationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LibraryCirculationRuleController extends Controller
{
    public function index(Request $request, ManageLibraryCirculationRules $rules): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return response()->json($rules->rules($actor)->orderBy('id')->paginate(50));
    }

    public function store(Request $request, ManageLibraryCirculationRules $rules): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $input = $request->validate([
            'library_category_id' => ['required', 'uuid'],
            'borrower_type' => ['required', 'in:student,employee,external_member'],
            'loan_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_active_loans' => ['required', 'integer', 'min:1', 'max:100'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:365'],
            'daily_fine_minor' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'max_fine_minor' => ['required', 'integer', 'min:0', 'max:9000000000000'],
            'currency' => ['required', 'regex:/^[A-Z]{3}$/'],
        ]);

        return response()->json(['data' => $rules->save($actor, $input)]);
    }
}
