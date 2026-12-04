<?php

namespace App\Http\Controllers\Api\V1\Sports;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Sports\Models\Sport;
use App\Domain\Sports\Models\Team;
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
    /** @return Builder<Sport>|Builder<Team>|Builder<TeamMembership> */
    private function records(string $register, string $institution): Builder
    {
        $query = match ($register) {
            'sports' => Sport::query(),
            'teams' => Team::query(),
            'team-memberships' => TeamMembership::query(),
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

    public function index(Request $request, string $register): JsonResponse
    {
        Gate::authorize('sports.registers.read');
        $scope = $this->institution();
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->records($register, $scope)->orderBy('id')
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
            'sports' => ['name' => ['required', 'string', 'max:120']],
            'teams' => ['name' => ['required', 'string', 'max:120'], 'sport_id' => ['required', 'uuid']],
            'team-memberships' => ['team_id' => ['required', 'uuid'], 'student_id' => ['required', 'uuid']],
            default => abort(404),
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
                $existing = (clone $query)->where('request_key', $keyHash)->first();
                if ($existing !== null) {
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
}
