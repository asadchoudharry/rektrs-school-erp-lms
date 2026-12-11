<?php

namespace App\Domain\Intelligence\Actions;

use App\Domain\Intelligence\Models\AiAssistantProfile;
use App\Domain\Intelligence\Models\AiRuntimePolicy;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ConfigureAiRuntimePolicy
{
    /** @param array<string, mixed> $input
     * @return array{policy:AiRuntimePolicy,replayed:bool}
     */
    public function handle(User $actor, AiAssistantProfile $profile, array $input): array
    {
        Gate::forUser($actor)->authorize('intelligence.runtime_policies.manage');

        if ((int) $input['cost_limit_microunits'] !== 0) {
            throw ValidationException::withMessages(['cost_limit_microunits' => 'Only zero monetary budgets are permitted.']);
        }

        return DB::transaction(function () use ($actor, $profile, $input): array {
            if ($profile->status !== 'approved') {
                throw ValidationException::withMessages(['profile' => 'Only an approved assistant profile may receive an active runtime policy.']);
            }

            $existing = AiRuntimePolicy::query()->where('policy_key', $input['policy_key'])->lockForUpdate()->first();
            if ($existing) {
                if (
                    (int) $existing->request_limit !== (int) $input['request_limit']
                    || (int) $existing->token_limit !== (int) $input['token_limit']
                    || (int) $existing->cost_limit_microunits !== (int) $input['cost_limit_microunits']
                    || (int) $existing->failure_threshold !== (int) $input['failure_threshold']
                    || (int) $existing->cooldown_seconds !== (int) $input['cooldown_seconds']
                ) {
                    throw ValidationException::withMessages(['policy_key' => 'Runtime policy identity was replayed with different limits.']);
                }

                return ['policy' => $existing, 'replayed' => true];
            }

            return [
                'policy' => AiRuntimePolicy::query()->create([
                    'ai_assistant_profile_id' => $profile->getKey(),
                    ...$input,
                    'request_count' => 0,
                    'token_count' => 0,
                    'cost_consumed_microunits' => 0,
                    'consecutive_failures' => 0,
                    'circuit_state' => 'closed',
                    'status' => 'active',
                    'approved_by' => $actor->getKey(),
                    'approved_at' => now(),
                ]),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
