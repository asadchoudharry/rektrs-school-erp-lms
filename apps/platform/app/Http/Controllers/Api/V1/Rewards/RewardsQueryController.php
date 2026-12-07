<?php

namespace App\Http\Controllers\Api\V1\Rewards;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Rewards\Models\RewardBadgeAward;
use App\Domain\Rewards\Models\RewardBadgeDefinition;
use App\Domain\Rewards\Models\RewardPointEntry;
use App\Http\Controllers\Controller;
use App\Http\Resources\RewardBadgeAwardResource;
use App\Http\Resources\RewardBadgeDefinitionResource;
use App\Http\Resources\RewardPointEntryResource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RewardsQueryController extends Controller
{
    public function students(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        $permission = Gate::forUser($actor)->allows('rewards.points.award') ? 'rewards.points.award' : 'rewards.badges.award';
        $context = $this->authorizeSchool($request, $permission);
        $this->validateSession($context);
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $rows = DB::table('students as s')
            ->where('s.tenant_id', $context->tenantId())->where('s.institution_id', $context->institutionId())
            ->where('s.status', 'active')
            ->whereIn('s.id', DB::table('enrollments')->where('tenant_id', $context->tenantId())
                ->where('campus_id', $context->campusId())->where('academic_session_id', $context->academicSessionId())
                ->where('status', 'active')->select('student_id'))
            ->when($this->teacherStudents($request, $context), fn ($query, $students) => $query->whereIn('s.id', $students))
            ->orderBy('s.student_number')->orderBy('s.id')
            ->paginate((int) ($filters['per_page'] ?? 25), ['s.id', 's.student_number', 's.given_name', 's.family_name'], 'page', (int) ($filters['page'] ?? 1));

        return response()->json([
            'data' => $rows->getCollection()->map(fn ($row) => ['id' => $row->id, 'attributes' => ['student_number' => $row->student_number, 'given_name' => $row->given_name, 'family_name' => $row->family_name]]),
            'links' => [],
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'per_page' => $rows->perPage()],
        ]);
    }

    public function leaderboard(Request $request): JsonResponse
    {
        $context = $this->authorizeSchool($request, 'rewards.leaderboard.read');
        $this->validateSession($context);
        $rows = DB::table('reward_point_entries as points')
            ->join('students', function ($join): void {
                $join->on('students.id', '=', 'points.student_id')->on('students.tenant_id', '=', 'points.tenant_id');
            })
            ->where('points.tenant_id', $context->tenantId())
            ->where('points.institution_id', $context->institutionId())
            ->where('points.campus_id', $context->campusId())
            ->where('points.academic_session_id', $context->academicSessionId())
            ->when($this->teacherStudents($request, $context), fn ($query, $students) => $query->whereIn('points.student_id', $students))
            ->selectRaw('points.student_id, students.student_number, students.given_name, students.family_name, SUM(points.points_delta)::bigint AS total_points')
            ->groupBy('points.student_id', 'students.student_number', 'students.given_name', 'students.family_name')
            ->orderByDesc('total_points')->orderBy('points.student_id')->limit(100)->get();

        return response()->json(['data' => $rows->values()->map(fn ($row, $index): array => [
            'rank' => $index + 1,
            'student_id' => $row->student_id,
            'student_number' => $row->student_number,
            'student_name' => trim($row->given_name.' '.$row->family_name),
            'total_points' => (int) $row->total_points,
        ]), 'meta' => ['scope' => $this->isAdmin($request, $context) ? 'campus_academic_session' : 'teacher_assigned_students', 'count' => $rows->count()]]);
    }

    public function badgeAwards(Request $request): AnonymousResourceCollection
    {
        $context = $this->authorizeSchool($request, 'rewards.badges.read');
        $this->validateSession($context);
        $filters = validator($request->query(), [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();

        return RewardBadgeAwardResource::collection(
            RewardBadgeAward::query()->where('institution_id', $context->institutionId())
                ->where('campus_id', $context->campusId())->where('academic_session_id', $context->academicSessionId())
                ->when($this->teacherStudents($request, $context), fn ($query, $students) => $query->whereIn('student_id', $students))
                ->with('badgeDefinition')->orderByDesc('awarded_at')->orderByDesc('id')
                ->paginate((int) ($filters['per_page'] ?? 25), ['*'], 'page', (int) ($filters['page'] ?? 1))->appends($filters),
        );
    }

    private function validateSession(TenantContext $context): void
    {
        if (! $context->campusId() || ! $context->academicSessionId()
            || ! DB::table('academic_sessions')->where('tenant_id', $context->tenantId())
                ->where('institution_id', $context->institutionId())->where('campus_id', $context->campusId())
                ->where('id', $context->academicSessionId())->exists()) {
            throw ValidationException::withMessages(['context' => 'Valid campus and academic session are required.']);
        }
    }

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
            ->where('campus_id', $campus)->where('academic_session_id', $session)
            ->when($this->teacherStudents($request, $context), fn ($query, $students) => $query->whereIn('student_id', $students));
    }

    /** @return Builder<RewardBadgeDefinition> */
    private function badgeQuery(Request $request): Builder
    {
        $context = $this->authorizeSchool($request, 'rewards.badges.read');

        return RewardBadgeDefinition::query()->where('institution_id', $context->institutionId());
    }

    private function isAdmin(Request $request, TenantContext $context): bool
    {
        return TenantMembership::query()->where('tenant_id', $context->tenantId())
            ->where('user_id', $request->user()->getKey())->where('status', 'active')
            ->where('role_key', 'institution_admin')->exists();
    }

    private function teacherStudents(Request $request, TenantContext $context): ?\Illuminate\Database\Query\Builder
    {
        if ($this->isAdmin($request, $context)) {
            return null;
        }
        $this->validateSession($context);

        return DB::table('enrollments as e')
            ->join('students as s', function ($join): void {
                $join->on('s.id', '=', 'e.student_id')->on('s.tenant_id', '=', 'e.tenant_id');
            })
            ->join('subject_offerings as o', function ($join): void {
                $join->on('o.academic_section_id', '=', 'e.academic_section_id')
                    ->on('o.tenant_id', '=', 'e.tenant_id')->on('o.academic_session_id', '=', 'e.academic_session_id');
            })
            ->join('academic_sections as sec', function ($join): void {
                $join->on('sec.id', '=', 'e.academic_section_id')->on('sec.tenant_id', '=', 'e.tenant_id');
            })
            ->join('academic_classes as cls', function ($join): void {
                $join->on('cls.id', '=', 'sec.academic_class_id')->on('cls.tenant_id', '=', 'sec.tenant_id');
            })
            ->join('academic_programs as p', function ($join): void {
                $join->on('p.id', '=', 'cls.academic_program_id')->on('p.tenant_id', '=', 'cls.tenant_id');
            })
            ->where('e.tenant_id', $context->tenantId())
            ->where('e.campus_id', $context->campusId())
            ->where('e.academic_session_id', $context->academicSessionId())
            ->where('e.status', 'active')->where('s.status', 'active')
            ->where('s.institution_id', $context->institutionId())
            ->where('p.institution_id', $context->institutionId())
            ->where('sec.campus_id', $context->campusId())->where('sec.status', 'active')
            ->where('o.teacher_user_id', $request->user()->getKey())->where('o.status', 'active')
            ->select('e.student_id')->distinct();
    }

    private function authorizeSchool(Request $request, string $permission): TenantContext
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::forUser($actor)->authorize($permission);
        $context = app(TenantContext::class);
        abort_unless($this->isAdmin($request, $context) || TenantMembership::query()
            ->where('tenant_id', $context->tenantId())->where('user_id', $actor->getKey())
            ->where('status', 'active')->where('role_key', 'teacher')->exists(), 403);
        $institution = $context->institutionId();
        if (! is_string($institution) || ! Str::isUuid($institution)
            || ! DB::table('institutions')->where('tenant_id', $context->tenantId())->where('id', $institution)->exists()) {
            throw ValidationException::withMessages(['context' => 'Valid institution context is required.']);
        }

        return $context;
    }
}
