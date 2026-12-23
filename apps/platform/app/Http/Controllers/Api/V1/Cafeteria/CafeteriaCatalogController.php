<?php

namespace App\Http\Controllers\Api\V1\Cafeteria;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Cafeteria\Actions\CreateCatalogRecord;
use App\Domain\Cafeteria\Models\MealPlan;
use App\Domain\Cafeteria\Models\Menu;
use App\Domain\Cafeteria\Models\MenuItem;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class CafeteriaCatalogController extends Controller
{
    public function index(Request $request, string $resource): JsonResponse
    {
        abort_unless(Gate::forUser($request->user())->any(['cafeteria.catalog.read', 'cafeteria.catalog.manage']), 403);

        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:active,inactive'],
            'q' => ['sometimes', 'string', 'max:180'],
        ]);

        $query = $this->query($resource);

        if (isset($input['status'])) {
            $query->where('status', $input['status']);
        }

        if (isset($input['q'])) {
            $query->where('name', 'ilike', '%'.$input['q'].'%');
        }

        $page = $query->orderBy('name')->orderBy('id')->paginate(
            (int) ($input['per_page'] ?? 25),
            ['*'],
            'page',
            (int) ($input['page'] ?? 1),
        );

        return response()->json([
            'data' => $page->items(),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $resource, string $record): JsonResponse
    {
        abort_unless(Gate::forUser($request->user())->any(['cafeteria.catalog.read', 'cafeteria.catalog.manage']), 403);

        return response()->json([
            'data' => $this->query($resource)->findOrFail($record),
        ]);
    }

    public function store(Request $request, string $resource, CreateCatalogRecord $action): JsonResponse
    {
        $result = $action->handle($request->user(), $resource, $request->all());

        return response()->json([
            'data' => $result['record'],
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? 200 : 201);
    }

    /** @return Builder<MealPlan>|Builder<Menu>|Builder<MenuItem> */
    private function query(string $resource): Builder
    {
        $context = app(TenantContext::class);

        abort_unless(
            is_string($context->institutionId()) && is_string($context->campusId()),
            422,
            'Institution and campus context are required.',
        );

        $model = match ($resource) {
            'menus' => Menu::class,
            'menu-items' => MenuItem::class,
            'meal-plans' => MealPlan::class,
            default => abort(404),
        };

        return $model::query()
            ->where('institution_id', $context->institutionId())
            ->where('campus_id', $context->campusId());
    }
}
