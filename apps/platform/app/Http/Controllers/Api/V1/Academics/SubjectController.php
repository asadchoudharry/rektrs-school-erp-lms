<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Actions\CreateSubject;
use App\Domain\Academics\Models\Subject;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateSubjectRequest;
use App\Http\Resources\SubjectResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class SubjectController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::forUser($request->user())->authorize('academics.structure.read');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');

        $validated = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100']]);

        return SubjectResource::collection(
            Subject::query()
                ->where('institution_id', $institutionId)
                ->orderBy('name')
                ->orderBy('id')
                ->paginate($validated['per_page'] ?? 25),
        );
    }

    public function store(CreateSubjectRequest $request, CreateSubject $action): JsonResponse
    {
        $subject = $action->handle($request->user(), $request->validated());

        return (new SubjectResource($subject))->response()->setStatusCode(201);
    }
}
