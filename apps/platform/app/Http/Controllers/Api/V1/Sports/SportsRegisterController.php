<?php

namespace App\Http\Controllers\Api\V1\Sports;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sports\Models\Competition;
use App\Domain\Sports\Models\PracticeSchedule;
use App\Domain\Sports\Models\Sport;
use App\Domain\Sports\Models\SportAchievement;
use App\Domain\Sports\Models\SportingEvent;
use App\Domain\Sports\Models\SportVenue;
use App\Domain\Sports\Models\Team;
use App\Domain\Sports\Models\TeamCoachAssignment;
use App\Domain\Sports\Models\TeamMembership;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SportsRegisterController extends Controller
{
    /** @return Builder<Sport>|Builder<Team>|Builder<TeamMembership>|Builder<SportingEvent>|Builder<Competition>|Builder<PracticeSchedule>|Builder<TeamCoachAssignment>|Builder<SportAchievement>|Builder<SportVenue> */
    private function records(string $register, string $institution): Builder
    {
        $query = match ($register) {
            'sports' => Sport::query(),
            'sporting-events' => SportingEvent::query(),
            'competitions' => Competition::query(),
            'practice-schedules' => PracticeSchedule::query(),
            'teams' => Team::query(),
            'team-memberships' => TeamMembership::query(),
            'team-coaches' => TeamCoachAssignment::query(),
            'achievements' => SportAchievement::query(),
            'venues' => SportVenue::query(),
            default => abort(404),
        };

        return $query->where('institution_id', $institution);
    }

    private function institution(): string
    {
        $context = app(TenantContext::class);
        $id = $context->institutionId();
        abort_unless(is_string($id) && Str::isUuid($id) && DB::table('institutions')
            ->where('tenant_id', $context->tenantId())->where('id', $id)->exists(), 403);

        return $id;
    }

    public function selection(Request $request, string $kind): JsonResponse
    {
        Gate::authorize('sports.registers.create');
        $institution = $this->institution();
        $tenant = app(TenantContext::class)->tenantId();
        $filters = $request->validate([
            'q' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = DB::table($kind === 'students' ? 'students' : 'employees')
            ->where('tenant_id', $tenant)->where('institution_id', $institution)->where('status', 'active');
        $name = $kind === 'students' ? "concat_ws(' ', given_name, middle_name, family_name)" : 'display_name';
        if (isset($filters['q'])) {
            $query->whereRaw("strpos(lower({$name}), lower(?)) > 0", [trim((string) $filters['q'])]);
        }
        $query->select('id')->selectRaw("{$name} AS display_name");
        if ($kind === 'students') {
            $query->selectSub(DB::table('enrollments as e')
                ->join('academic_sections as s', 's.id', '=', 'e.academic_section_id')
                ->join('academic_classes as c', 'c.id', '=', 's.academic_class_id')
                ->whereColumn('e.student_id', 'students.id')
                ->where('e.tenant_id', $tenant)->where('s.tenant_id', $tenant)->where('c.tenant_id', $tenant)
                ->where('e.status', 'active')->orderByDesc('e.started_on')->orderBy('e.id')
                ->limit(1)->select('c.name'), 'class');
        } else {
            $query->addSelect('designation_code as role');
        }
        $page = $query->orderBy('display_name')->orderBy('id')
            ->paginate((int) ($filters['per_page'] ?? 25), ['*'], 'page', (int) ($filters['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]]);
    }

    public function index(Request $request, string $register): JsonResponse
    {
        Gate::authorize('sports.registers.read');
        $scope = $this->institution();
        $filters = match ($register) {
            'sports', 'venues' => ['name'],
            'teams' => ['name', 'sport_id'],
            'team-memberships' => ['team_id', 'student_id'],
            'sporting-events' => ['name', 'sport_id', 'venue_id'],
            'competitions' => ['name', 'sport_id', 'team_id', 'sporting_event_id'],
            'practice-schedules' => ['sport_id', 'team_id', 'venue_id'],
            'team-coaches' => ['team_id', 'employee_id', 'role'],
            'achievements' => ['name', 'sport_id', 'competition_id', 'year', 'medal'],
            default => abort(404),
        };
        $rules = [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
        foreach ($filters as $filter) {
            $rules[$filter] = match ($filter) {
                'name' => ['sometimes', 'string', 'min:1', 'max:120'],
                'role' => ['sometimes', 'in:head,assistant'],
                'medal' => ['sometimes', 'in:gold,silver,trophy'],
                'year' => ['sometimes', 'integer', 'min:1900', 'max:2100'],
                default => ['sometimes', 'uuid'],
            };
        }

        foreach (array_keys($request->query()) as $parameter) {
            if (! array_key_exists($parameter, $rules)) {
                throw ValidationException::withMessages([$parameter => 'Unsupported register filter.']);
            }
        }

        $input = $request->validate($rules);
        $query = $this->records($register, $scope);
        foreach ($filters as $filter) {
            if (! array_key_exists($filter, $input)) {
                continue;
            }
            if ($filter === 'name') {
                $query->whereRaw('strpos(lower(name), lower(?)) > 0', [trim((string) $input[$filter])]);
            } else {
                $query->where($filter, $input[$filter]);
            }
        }

        $page = $query->orderBy('id')
            ->paginate((int) ($input['per_page'] ?? 25), ['*'], 'page', (int) ($input['page'] ?? 1));

        return response()->json(['data' => $page->items(), 'meta' => [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ]]);
    }

    public function show(string $register, string $record): JsonResponse
    {
        Gate::authorize('sports.registers.read');

        return response()->json(['data' => $this->records($register, $this->institution())->findOrFail($record)]);
    }

    /** @param 'sports'|'teams'|'team-memberships'|'sporting-events'|'competitions'|'practice-schedules'|'team-coaches'|'achievements'|'venues' $register */
    public function store(Request $request, string $register): JsonResponse
    {
        Gate::authorize('sports.registers.create');
        $institution = $this->institution();
        $tenant = app(TenantContext::class)->tenantId();
        $actor = (string) $request->user()?->getAuthIdentifier();
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || strlen($key) < 8 || strlen($key) > 128) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'A key of 8 to 128 characters is required.']);
        }

        $rules = match ($register) {
            'sports', 'venues' => ['name' => ['required', 'string', 'max:120']],
            'teams' => ['name' => ['required', 'string', 'max:120'], 'sport_id' => ['required', 'uuid']],
            'team-memberships' => ['team_id' => ['required', 'uuid'], 'student_id' => ['required', 'uuid']],
            'sporting-events' => [
                'name' => ['required', 'string', 'max:120'],
                'sport_id' => ['required', 'uuid'],
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
                'ends_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:starts_at'],
                'venue_id' => ['sometimes', 'required', 'uuid'],
            ],
            'competitions' => [
                'name' => ['required', 'string', 'max:120'],
                'sporting_event_id' => ['required', 'uuid'],
                'team_id' => ['required', 'uuid'],
            ],
            'practice-schedules' => [
                'team_id' => ['required', 'uuid'],
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'],
                'ends_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:starts_at'],
                'venue_id' => ['sometimes', 'required', 'uuid'],
            ],
            'team-coaches' => [
                'team_id' => ['required', 'uuid'],
                'employee_id' => ['required', 'uuid'],
                'role' => ['required', 'in:head,assistant'],
            ],
            'achievements' => [
                'competition_id' => ['required', 'uuid'],
                'name' => ['required', 'string', 'max:120'],
                'year' => ['required', 'integer', 'min:1900', 'max:2100'],
                'medal' => ['required', 'in:gold,silver,trophy'],
            ],
        };
        $input = $request->validate($rules);
        foreach ($input as $field => $value) {
            $input[$field] = trim((string) $value);
            if ($input[$field] === '') {
                throw ValidationException::withMessages([$field => 'A value is required.']);
            }
        }
        ksort($input);
        $keyHash = hash('sha256', $key);
        $checksum = hash('sha256', json_encode([$tenant, $institution, $actor, $register, $input], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($register, $institution, $tenant, $actor, $keyHash, $checksum, $input): JsonResponse {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sports:{$tenant}:{$institution}:{$register}"]);
                $query = $this->records($register, $institution);
                $existing = (clone $query)->withTrashed()->where('request_key', $keyHash)->first();
                if ($existing !== null) {
                    abort_if($existing->getAttribute('deleted_at') !== null, 409, 'The original record was deleted.');
                    if (! hash_equals((string) $existing->getAttribute('request_checksum'), $checksum)) {
                        throw ValidationException::withMessages(['Idempotency-Key' => 'The key was already used for a different request.']);
                    }

                    return response()->json(['data' => $existing, 'meta' => ['replayed' => true]]);
                }

                if ($register === 'teams') {
                    if (! $this->records('sports', $institution)->whereKey($input['sport_id'])->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['sport_id' => 'Select an available sport.']);
                    }
                }
                if ($register === 'team-memberships') {
                    if (! $this->records('teams', $institution)->whereKey($input['team_id'])->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['team_id' => 'Select an available team.']);
                    }
                    if (! DB::table('students')->where('tenant_id', $tenant)->where('institution_id', $institution)
                        ->where('id', $input['student_id'])->where('status', 'active')->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['student_id' => 'Select an active student in this school.']);
                    }
                }

                if ($register === 'sporting-events') {
                    if (! $this->records('sports', $institution)->whereKey($input['sport_id'])->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['sport_id' => 'Select an available sport.']);
                    }
                }

                if (in_array($register, ['competitions', 'practice-schedules'], true)) {
                    $team = $this->records('teams', $institution)->whereKey($input['team_id'])->lockForUpdate()->first();
                    if ($team === null) {
                        throw ValidationException::withMessages(['team_id' => 'Select an available team.']);
                    }
                    $input['sport_id'] = (string) $team->getAttribute('sport_id');

                    if ($register === 'competitions') {
                        $event = $this->records('sporting-events', $institution)->whereKey($input['sporting_event_id'])->lockForUpdate()->first();
                        if ($event === null || (string) $event->getAttribute('sport_id') !== $input['sport_id']) {
                            throw ValidationException::withMessages(['sporting_event_id' => 'Select an available event for this sport.']);
                        }
                    }

                    if ($register === 'practice-schedules' && $this->records('practice-schedules', $institution)
                        ->where('team_id', $input['team_id'])
                        ->where('starts_at', '<', $input['ends_at'])
                        ->where('ends_at', '>', $input['starts_at'])->exists()) {
                        throw ValidationException::withMessages(['starts_at' => 'This team already has an overlapping practice.']);
                    }
                }

                if ($register === 'team-coaches') {
                    if (! $this->records('teams', $institution)->whereKey($input['team_id'])->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['team_id' => 'Select an available team.']);
                    }
                    $employee = DB::table('employees')->where('tenant_id', $tenant)->where('institution_id', $institution)
                        ->where('id', $input['employee_id'])->where('status', 'active')->lockForUpdate()->first();
                    if ($employee === null) {
                        throw ValidationException::withMessages(['employee_id' => 'Select an active employee in this school.']);
                    }
                }

                if ($register === 'achievements') {
                    $competition = $this->records('competitions', $institution)->whereKey($input['competition_id'])->lockForUpdate()->first();
                    if ($competition === null) {
                        throw ValidationException::withMessages(['competition_id' => 'Select an available competition.']);
                    }
                    $input['sport_id'] = (string) $competition->getAttribute('sport_id');
                }

                if (isset($input['venue_id'])) {
                    $venue = $this->records('venues', $institution)->whereKey($input['venue_id'])->lockForUpdate()->first();
                    if ($venue === null) {
                        throw ValidationException::withMessages(['venue_id' => 'Select an available venue in this school.']);
                    }
                }

                $record = $query->create([
                    ...$input,
                    'institution_id' => $institution,
                    'request_key' => $keyHash,
                    'request_checksum' => $checksum,
                ]);
                AuditEvent::query()->create([
                    'tenant_id' => $tenant,
                    'actor_id' => $actor,
                    'action' => 'sports.'.$register.'.created',
                    'aggregate_type' => $register,
                    'aggregate_id' => $record->getKey(),
                    'after' => $input,
                    'metadata' => ['request_checksum' => $checksum],
                    'occurred_at' => now(),
                ]);

                return response()->json(['data' => $record, 'meta' => ['replayed' => false]], 201);
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23505', '23503'], true)) {
                throw ValidationException::withMessages(['register' => 'The record already exists or a selected reference is unavailable.']);
            }

            throw $exception;
        }
    }

    public function update(Request $request, string $record): JsonResponse
    {
        Gate::authorize('sports.registers.update');
        $institution = $this->institution();
        $tenant = app(TenantContext::class)->tenantId();
        $actor = (string) $request->user()?->getAuthIdentifier();
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || strlen($key) < 8 || strlen($key) > 128) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'A key of 8 to 128 characters is required.']);
        }
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $name = trim((string) $input['name']);
        $version = (int) $input['version'];
        if ($name === '') {
            throw ValidationException::withMessages(['name' => 'A name is required.']);
        }
        $keyHash = hash('sha256', $key);
        $checksum = hash('sha256', json_encode([$tenant, $institution, $actor, $record, $name, $version], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($institution, $tenant, $actor, $record, $name, $version, $keyHash, $checksum): JsonResponse {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sports:{$tenant}:{$institution}:sports"]);
                $sport = Sport::query()->where('institution_id', $institution)->lockForUpdate()->findOrFail($record);
                $receipt = DB::table('sport_edit_receipts')->where('tenant_id', $tenant)
                    ->where('institution_id', $institution)->where('request_key', $keyHash)->first();
                if ($receipt !== null) {
                    if (! hash_equals((string) $receipt->request_checksum, $checksum)) {
                        throw ValidationException::withMessages(['Idempotency-Key' => 'The key was already used for a different request.']);
                    }

                    return response()->json(['data' => json_decode((string) $receipt->response_body, true, 512, JSON_THROW_ON_ERROR), 'meta' => ['replayed' => true]]);
                }

                abort_if((int) $sport->getAttribute('version') !== $version, 409, 'The sport has changed. Reload before editing.');
                $before = ['name' => $sport->getAttribute('name'), 'version' => $version];
                $sport->update(['name' => $name, 'version' => $version + 1]);
                $after = ['name' => $name, 'version' => $version + 1];
                AuditEvent::query()->create([
                    'tenant_id' => $tenant,
                    'actor_id' => $actor,
                    'action' => 'sports.sports.updated',
                    'aggregate_type' => 'sports',
                    'aggregate_id' => $record,
                    'before' => $before,
                    'after' => $after,
                    'metadata' => ['request_checksum' => $checksum],
                    'occurred_at' => now(),
                ]);
                $response = $sport->toArray();
                DB::table('sport_edit_receipts')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenant,
                    'institution_id' => $institution,
                    'sport_id' => $record,
                    'request_key' => $keyHash,
                    'request_checksum' => $checksum,
                    'response_body' => json_encode($response, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);

                return response()->json(['data' => $response, 'meta' => ['replayed' => false]]);
            }, attempts: 3);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23505') {
                throw ValidationException::withMessages(['name' => 'The sport name is already in use.']);
            }

            throw $exception;
        }
    }

    public function destroy(Request $request, string $register, string $record): JsonResponse
    {
        Gate::authorize('sports.registers.delete');
        $institution = $this->institution();
        $tenant = app(TenantContext::class)->tenantId();
        $actor = (string) $request->user()?->getAuthIdentifier();
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || strlen($key) < 8 || strlen($key) > 128) {
            throw ValidationException::withMessages(['Idempotency-Key' => 'A key of 8 to 128 characters is required.']);
        }
        $input = $request->validate($register === 'sports' ? ['version' => ['required', 'integer', 'min:1']] : []);
        $keyHash = hash('sha256', $key);
        $checksum = hash('sha256', json_encode([$tenant, $institution, $actor, $register, $record, $input], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($register, $record, $institution, $tenant, $actor, $keyHash, $checksum, $input): JsonResponse {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["sports:{$tenant}:{$institution}:{$register}"]);
                $query = $this->records($register, $institution)->withTrashed();
                $target = (clone $query)->lockForUpdate()->findOrFail($record);
                abort_if($target->getAttribute('deleted_at') !== null && $target->getAttribute('delete_request_key') !== $keyHash, 404);
                $receipt = (clone $query)->where('delete_request_key', $keyHash)->first();
                if ($receipt !== null) {
                    if (! hash_equals((string) $receipt->getAttribute('delete_request_checksum'), $checksum)) {
                        throw ValidationException::withMessages(['Idempotency-Key' => 'The key was already used for a different deletion.']);
                    }

                    return response()->json(['data' => ['id' => $record, 'deleted' => true], 'meta' => ['replayed' => true]]);
                }

                abort_if($target->getAttribute('deleted_at') !== null, 404);
                abort_if($register === 'sports' && (int) $target->getAttribute('version') !== (int) $input['version'], 409, 'The sport has changed. Reload before deleting.');

                $dependencies = match ($register) {
                    'sports' => ['teams' => 'sport_id', 'sporting-events' => 'sport_id', 'achievements' => 'sport_id'],
                    'teams' => ['team-memberships' => 'team_id', 'team-coaches' => 'team_id', 'competitions' => 'team_id', 'practice-schedules' => 'team_id'],
                    'sporting-events' => ['competitions' => 'sporting_event_id'],
                    'competitions' => ['achievements' => 'competition_id'],
                    'venues' => ['sporting-events' => 'venue_id', 'practice-schedules' => 'venue_id'],
                    default => [],
                };
                foreach ($dependencies as $child => $column) {
                    abort_if($this->records($child, $institution)->where($column, $record)->exists(), 409, 'Remove dependent records first.');
                }

                $before = $target->toArray();
                $target->update(['delete_request_key' => $keyHash, 'delete_request_checksum' => $checksum]);
                $target->delete();
                AuditEvent::query()->create([
                    'tenant_id' => $tenant,
                    'actor_id' => $actor,
                    'action' => 'sports.'.$register.'.deleted',
                    'aggregate_type' => $register,
                    'aggregate_id' => $record,
                    'before' => $before,
                    'after' => ['deleted' => true],
                    'metadata' => ['institution_id' => $institution, 'request_checksum' => $checksum],
                    'occurred_at' => now(),
                ]);

                return response()->json(['data' => ['id' => $record, 'deleted' => true], 'meta' => ['replayed' => false]]);
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23505', '23503'], true)) {
                throw ValidationException::withMessages(['register' => 'The deletion conflicts with existing records or request evidence.']);
            }

            throw $exception;
        }
    }
}
