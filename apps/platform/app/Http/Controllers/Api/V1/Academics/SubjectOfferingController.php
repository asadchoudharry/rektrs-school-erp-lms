<?php

namespace App\Http\Controllers\Api\V1\Academics;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Academics\Actions\CreateSubjectOffering;
use App\Domain\Academics\Actions\DeleteSubjectOffering;
use App\Domain\Academics\Actions\UpdateSubjectOffering;
use App\Domain\Academics\Models\SubjectOffering;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateSubjectOfferingRequest;
use App\Http\Requests\UpdateSubjectOfferingRequest;
use App\Http\Resources\SubjectOfferingResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

final class SubjectOfferingController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::forUser($request->user())->authorize('academics.structure.read');
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        abort_unless(is_string($institutionId) && is_string($campusId), 422, 'Institution and campus context are required.');

        $input = $request->validate([
            'academic_session_id' => ['sometimes', 'uuid'],
            'academic_section_id' => ['sometimes', 'uuid'],
            'subject_id' => ['sometimes', 'uuid'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $query = SubjectOffering::query()
            ->where('subject_offerings.tenant_id', $tenantId)
            ->whereHas('academicSession', fn (Builder $query) => $query->where('tenant_id', $tenantId)->where('institution_id', $institutionId)->where('campus_id', $campusId))
            ->whereHas('academicSection', fn (Builder $query) => $query->where('tenant_id', $tenantId)->where('campus_id', $campusId))
            ->whereHas('subject', fn (Builder $query) => $query->where('tenant_id', $tenantId)->where('institution_id', $institutionId))
            ->with(['subject', 'academicSection.academicClass']);

        foreach (['academic_session_id', 'academic_section_id', 'subject_id'] as $field) {
            if (isset($input[$field])) {
                $query->where($field, $input[$field]);
            }
        }

        return SubjectOfferingResource::collection($query->orderBy('id')->paginate($input['per_page'] ?? 25));
    }

    public function update(UpdateSubjectOfferingRequest $request, string $subjectOffering, UpdateSubjectOffering $action): JsonResponse
    {
        return (new SubjectOfferingResource($action->handle($request->user(), $subjectOffering, $request->validated())))->response();
    }

    public function destroy(Request $request, string $subjectOffering, DeleteSubjectOffering $action): JsonResponse
    {
        $action->handle($request->user(), $subjectOffering);

        return response()->json(['data' => ['type' => 'subject_offering_deletions', 'id' => $subjectOffering]]);
    }

    public function store(CreateSubjectOfferingRequest $request, CreateSubjectOffering $action): JsonResponse
    {
        $offering = $action->handle($request->user(), $request->validated());

        return (new SubjectOfferingResource($offering))->response()->setStatusCode(201);
    }
}
