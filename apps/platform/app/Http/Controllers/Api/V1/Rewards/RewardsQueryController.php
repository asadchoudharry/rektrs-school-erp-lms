<?php

namespace App\Http\Controllers\Api\V1\Rewards;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Rewards\Models\RewardBadgeDefinition;
use App\Domain\Rewards\Models\RewardPointEntry;
use App\Http\Controllers\Controller;
use App\Http\Resources\RewardBadgeDefinitionResource;
use App\Http\Resources\RewardPointEntryResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RewardsQueryController extends Controller
{
    public function points(Request $request): AnonymousResourceCollection
    {
        $query = $this->pointQuery($request);
        $filters = validator($request->query(), [
            'student_id' => ['sometimes', 'required', 'uuid'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();

        if (isset($filters['student_id'])) {
            $query->where('student_id', $filters['student_id']);
        }

        return RewardPointEntryResource::collection(
            $query->orderByDesc('created_at')->orderByDesc('id')
                ->paginate((int) ($filters['per_page'] ?? 25), ['*'], 'page', (int) ($filters['page'] ?? 1))
                ->appends($filters),
        );
    }

    public function point(Request $request, string $entry): RewardPointEntryResource
    {
        return new RewardPointEntryResource($this->pointQuery($request)->findOrFail($entry));
    }

    public function badges(Request $request): AnonymousResourceCollection
    {
        $query = $this->badgeQuery($request);
        $filters = validator($request->query(), [
            'icon' => ['sometimes', 'required', 'in:medal,trophy,star'],
            'q' => ['sometimes', 'required', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();

        if (isset($filters['icon'])) {
            $query->where('icon', $filters['icon']);
        }
        if (isset($filters['q'])) {
            $query->whereRaw('strpos(lower(name), lower(?)) > 0', [(string) $filters['q']]);
        }

        return RewardBadgeDefinitionResource::collection(
            $query->orderBy('name')->orderBy('id')
                ->paginate((int) ($filters['per_page'] ?? 25), ['*'], 'page', (int) ($filters['page'] ?? 1))
                ->appends($filters),
        );
    }

    public function badge(Request $request, string $badge): RewardBadgeDefinitionResource
    {
        return new RewardBadgeDefinitionResource($this->badgeQuery($request)->findOrFail($badge));
    }

    /** @return Builder<RewardPointEntry> */
    private function pointQuery(Request $request): Builder
    {
        $context = $this->authorizeSchool($request, 'rewards.points.read');
        $campus = $context->campusId();
        $session = $context->academicSessionId();
        if (! is_string($campus) || ! Str::isUuid($campus) || ! is_string($session) || ! Str::isUuid($session)) {
            throw ValidationException::withMessages(['context' => 'Campus and academic session are required.']);
        }
        if (! DB::table('academic_sessions')->where('tenant_id', $context->tenantId())
            ->where('institution_id', $context->institutionId())->where('campus_id', $campus)
            ->where('id', $session)->exists()) {
            throw ValidationException::withMessages(['context' => 'Invalid school context.']);
        }

        return RewardPointEntry::query()->where('institution_id', $context->institutionId())
            ->where('campus_id', $campus)->where('academic_session_id', $session);
    }

    /** @return Builder<RewardBadgeDefinition> */
    private function badgeQuery(Request $request): Builder
    {
        $context = $this->authorizeSchool($request, 'rewards.badges.read');

        return RewardBadgeDefinition::query()->where('institution_id', $context->institutionId());
    }

    private function authorizeSchool(Request $request, string $permission): TenantContext
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::forUser($actor)->authorize($permission);
        abort_unless(TenantMembership::query()->where('user_id', $actor->getKey())
            ->where('status', 'active')->where('role_key', 'institution_admin')->exists(), 403);

        $context = app(TenantContext::class);
        $institution = $context->institutionId();
        if (! is_string($institution) || ! Str::isUuid($institution)
            || ! DB::table('institutions')->where('tenant_id', $context->tenantId())->where('id', $institution)->exists()) {
            throw ValidationException::withMessages(['context' => 'Valid institution context is required.']);
        }

        return $context;
    }
}
