<?php

namespace App\Http\Controllers\Api\V1\Sis;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Sis\Actions\LinkSisPortalIdentity;
use App\Domain\Sis\Models\SisPortalIdentity;
use App\Http\Controllers\Controller;
use App\Http\Requests\LinkSisPortalIdentityRequest;
use App\Http\Resources\StudentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class SisPortalController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('sis.portal.self');
        $institutionId = app(TenantContext::class)->institutionId();
        abort_unless(is_string($institutionId), 422, 'Institution context is required.');

        $identity = SisPortalIdentity::query()
            ->where('institution_id', $institutionId)
            ->where('user_id', $request->user()->getKey())
            ->where('status', 'active')
            ->firstOrFail();

        if ($identity->role_type === 'student') {
            $students = collect([$identity->student()
                ->where('institution_id', $institutionId)
                ->with($this->studentRelations())
                ->firstOrFail()]);
        } else {
            $guardian = $identity->guardian()
                ->whereHas('students', fn ($query) => $query->where('institution_id', $institutionId))
                ->firstOrFail();
            $students = $guardian->students()
                ->where('institution_id', $institutionId)
                ->with($this->studentRelations())
                ->orderBy('given_name')
                ->get();
        }

        return response()->json([
            'data' => [
                'type' => 'sis_portal_views',
                'id' => $identity->getKey(),
                'attributes' => [
                    'role_type' => $identity->role_type,
                    'students' => $students->map(fn ($student): array => $this->portalStudent($request, $identity, $student))->values(),
                    'capabilities' => $identity->role_type === 'guardian'
                        ? ['view_profile', 'view_enrollment', 'view_lifecycle', 'request_profile_correction']
                        : ['view_profile', 'view_enrollment', 'view_lifecycle'],
                ],
            ],
        ]);
    }

    public function store(
        LinkSisPortalIdentityRequest $request,
        LinkSisPortalIdentity $link,
    ): JsonResponse {
        $idempotencyKey = $request->header('Idempotency-Key');
        abort_unless(is_string($idempotencyKey), Response::HTTP_BAD_REQUEST, 'A valid Idempotency-Key header is required.');
        $result = $link->handle($request->user(), $request->validated(), $idempotencyKey);

        return response()->json([
            'data' => [
                'type' => 'sis_portal_identities',
                'id' => $result['identity']->getKey(),
                'attributes' => [
                    'user_id' => $result['identity']->user_id,
                    'role_type' => $result['identity']->role_type,
                    'student_id' => $result['identity']->student_id,
                    'guardian_id' => $result['identity']->guardian_id,
                    'status' => $result['identity']->status,
                    'replayed' => $result['replayed'],
                ],
            ],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    /** @return array<int|string, mixed> */
    private function studentRelations(): array
    {
        return [
            'household',
            'guardians' => fn ($query) => $query->orderByDesc('student_guardians.is_primary'),
            'enrollments' => fn ($query) => $query->latest('started_on'),
            'lifecycleEvents' => fn ($query) => $query->latest('occurred_at')->limit(20),
        ];
    }

    /** @return array<string, mixed> */
    private function portalStudent(Request $request, SisPortalIdentity $identity, mixed $student): array
    {
        $document = (new StudentResource($student))->resolve($request);
        if ($identity->role_type !== 'guardian') {
            return $document;
        }

        $guardians = $document['attributes']['guardians'] ?? [];
        if ($guardians instanceof Collection) {
            $guardians = $guardians->all();
        }
        if (! is_array($guardians)) {
            $guardians = [];
        }
        /** @var list<array{id:mixed}> $guardianRows */
        $guardianRows = array_values(array_filter($guardians, fn (mixed $guardian): bool => is_array($guardian) && array_key_exists('id', $guardian)));
        $document['attributes']['guardians'] = collect($guardianRows)
            ->filter(fn (array $guardian): bool => $guardian['id'] === $identity->guardian_id)
            ->values()
            ->all();

        return $document;
    }
}
