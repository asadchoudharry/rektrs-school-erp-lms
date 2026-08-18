<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Models\Student;
use App\Domain\Sis\Models\StudentIdentityAlias;
use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StudentDirectoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::forUser($request->user())->authorize('sis.students.read');
        $validated = validator($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'withdrawn', 'graduated', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:10', 'max:100'],
        ])->validate();

        $query = Student::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->whereNotIn('id', StudentIdentityAlias::query()->select('alias_student_id'))
            ->with([
                'household',
                'guardians' => fn ($query) => $query->orderByDesc('student_guardians.is_primary'),
                'enrollments' => fn ($query) => $query->latest('started_on'),
            ]);

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (isset($validated['q'])) {
            $search = trim((string) $validated['q']);
            $query->where(function ($query) use ($search): void {
                $query
                    ->where('student_number', 'ilike', "%{$search}%")
                    ->orWhereRaw("CONCAT_WS(' ', given_name, middle_name, family_name) ILIKE ?", ["%{$search}%"])
                    ->orWhereHas('household', fn ($household) => $household->where('display_name', 'ilike', "%{$search}%"))
                    ->orWhereHas('guardians', fn ($guardian) => $guardian->whereRaw("CONCAT_WS(' ', given_name, family_name) ILIKE ?", ["%{$search}%"]));
            });
        }

        return StudentResource::collection(
            $query->orderBy('given_name')->orderBy('family_name')->paginate((int) ($validated['per_page'] ?? 25)),
        );
    }

    public function show(Request $request, string $student): StudentResource
    {
        Gate::forUser($request->user())->authorize('sis.students.read');

        $alias = StudentIdentityAlias::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->where('alias_student_id', $student)
            ->first();
        $resolvedStudentId = $alias instanceof StudentIdentityAlias
            ? (string) $alias->canonical_student_id
            : $student;
        $record = Student::query()
            ->where('institution_id', app(TenantContext::class)->institutionId())
            ->with([
                'household',
                'guardians' => fn ($query) => $query->orderByDesc('student_guardians.is_primary'),
                'enrollments' => fn ($query) => $query->latest('started_on'),
                'lifecycleEvents' => fn ($query) => $query->latest('occurred_at')->limit(20),
            ])
            ->findOrFail($resolvedStudentId);

        return (new StudentResource($record))->additional(['meta' => [
            'resolved_from_student_id' => $alias?->alias_student_id,
            'canonical_student_id' => $record->getKey(),
        ]]);
    }
}
