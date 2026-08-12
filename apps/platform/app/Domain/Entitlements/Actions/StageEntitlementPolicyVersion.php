<?php

namespace App\Domain\Entitlements\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Entitlements\Support\EntitlementEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StageEntitlementPolicyVersion
{
    /** @return array{version:object,replayed:bool} */
    public function handle(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.entitlements.policies.request');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = Plan::query()->whereKey($planId)->lockForUpdate()->firstOrFail();
            $features = collect($input['features'])->sortBy('feature_key')->values()->all();
            $checksum = EntitlementEvidence::checksum([
                'plan_id' => $plan->getKey(),
                'features' => $features,
                'quota_limits' => $input['quota_limits'],
            ]);
            $existing = DB::table('entitlement_policy_versions')
                ->where('policy_key', $input['policy_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->plan_id !== $plan->getKey() || $existing->content_checksum !== $checksum) {
                    throw ValidationException::withMessages([
                        'policy_key' => 'Policy key was replayed with different entitlement content.',
                    ]);
                }

                return ['version' => $existing, 'replayed' => true];
            }

            $id = (string) Str::uuid7();
            $version = ((int) DB::table('entitlement_policy_versions')
                ->where('plan_id', $plan->getKey())
                ->max('version')) + 1;
            $now = now();

            DB::table('entitlement_policy_versions')->insert([
                'id' => $id,
                'plan_id' => $plan->getKey(),
                'policy_key' => $input['policy_key'],
                'version' => $version,
                'status' => 'draft',
                'features' => json_encode($features, JSON_THROW_ON_ERROR),
                'quota_limits' => json_encode($input['quota_limits'], JSON_THROW_ON_ERROR),
                'requested_by_hash' => EntitlementEvidence::actorHash($actor),
                'content_checksum' => $checksum,
                'effective_at' => $input['effective_at'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            AuditEvent::query()->create([
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.policy.staged',
                'aggregate_type' => 'entitlement_policy_version',
                'aggregate_id' => $id,
                'after' => ['plan_code' => $plan->code, 'version' => $version, 'content_checksum' => $checksum],
                'occurred_at' => $now,
            ]);

            return [
                'version' => DB::table('entitlement_policy_versions')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
