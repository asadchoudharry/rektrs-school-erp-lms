<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\FrontOfficeCall;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterFrontOfficeCall
{
    /** @return array{tenant_id:string,institution_id:string,campus_id:string} */
    public function scope(): array
    {
        $context = app(TenantContext::class);
        $institution = $context->institutionId();
        $campus = $context->campusId();
        abort_unless(is_string($institution) && is_string($campus), 422, 'School context is required.');

        return ['tenant_id' => $context->tenantId(), 'institution_id' => $institution, 'campus_id' => $campus];
    }

    /** @return Builder<FrontOfficeCall> */
    public function calls(User $actor): Builder
    {
        $scope = $this->scope();
        Gate::forUser($actor)->authorize('operations.front_office.calls.read');

        return FrontOfficeCall::query()->where($scope);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{call:FrontOfficeCall,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        $scope = $this->scope();
        Gate::forUser($actor)->authorize('operations.front_office.calls.register');
        $payload = [
            ...$scope,
            'recorded_by' => $actor->getKey(),
            'direction' => $input['direction'],
            'contact_name' => trim((string) $input['contact_name']),
            'phone_number' => trim((string) $input['phone_number']),
            'called_at' => Carbon::parse($input['called_at'])->utc()->toIso8601String(),
            'duration_seconds' => isset($input['duration_seconds']) ? (int) $input['duration_seconds'] : null,
            'notes' => $input['notes'] ?? null,
        ];
        $checksum = hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), (string) config('app.key'));

        return DB::transaction(function () use ($actor, $scope, $input, $payload, $checksum): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$scope['tenant_id'].':front-office-call:'.$input['call_key']]);
            $existing = FrontOfficeCall::query()->where('call_key', $input['call_key'])->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_checksum, $checksum)) {
                    throw ValidationException::withMessages(['call_key' => 'Call replay does not match the original scope, actor or input.']);
                }

                return ['call' => $existing, 'replayed' => true];
            }

            $call = FrontOfficeCall::query()->create([
                ...$payload,
                'call_key' => $input['call_key'],
                'request_checksum' => $checksum,
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $scope['tenant_id'],
                'actor_id' => $actor->getKey(),
                'action' => 'operations.front_office.call_registered',
                'aggregate_type' => 'front_office_call',
                'aggregate_id' => $call->getKey(),
                'after' => ['direction' => $call->direction, 'called_at' => $payload['called_at']],
                'metadata' => [],
                'occurred_at' => now(),
            ]);

            return ['call' => $call, 'replayed' => false];
        }, attempts: 3);
    }
}
