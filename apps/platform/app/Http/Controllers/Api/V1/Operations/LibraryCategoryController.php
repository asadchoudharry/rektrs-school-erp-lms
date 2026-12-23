<?php

namespace App\Http\Controllers\Api\V1\Operations;

use App\Domain\Operations\Actions\ManageLibraryCategories;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class LibraryCategoryController extends Controller
{
    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        return $actor;
    }

    public function index(Request $request, ManageLibraryCategories $categories): JsonResponse
    {
        $query = $categories->categories();
        Gate::forUser($this->actor($request))->authorize('operations.library.read');
        $input = $request->validate(['q' => ['nullable', 'string', 'max:120'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        if (isset($input['q'])) {
            $query->whereRaw('strpos(lower(name), lower(?)) > 0', [$input['q']]);
        }

        return response()->json($query->orderBy('name')->orderBy('id')->paginate((int) ($input['per_page'] ?? 25)));
    }

    public function show(Request $request, string $category, ManageLibraryCategories $categories): JsonResponse
    {
        $query = $categories->categories();
        Gate::forUser($this->actor($request))->authorize('operations.library.read');

        return response()->json(['data' => $query->findOrFail($category)]);
    }

    public function store(Request $request, ManageLibraryCategories $categories): JsonResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:160']]);

        return response()->json(['data' => $categories->save($this->actor($request), (string) $input['name'])], 201);
    }

    public function update(Request $request, string $category, ManageLibraryCategories $categories): JsonResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:160']]);

        return response()->json(['data' => $categories->save($this->actor($request), (string) $input['name'], $category)]);
    }

    public function destroy(Request $request, string $category, ManageLibraryCategories $categories): JsonResponse
    {
        $categories->remove($this->actor($request), $category);

        return response()->json(null, 204);
    }

    public function assign(Request $request, string $item, ManageLibraryCategories $categories): JsonResponse
    {
        $input = $request->validate(['library_category_id' => ['present', 'nullable', 'uuid']]);

        return response()->json(['data' => $categories->assign($this->actor($request), $item, $input['library_category_id'] === null ? null : (string) $input['library_category_id'])]);
    }
}
