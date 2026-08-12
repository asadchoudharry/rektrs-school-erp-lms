<?php

namespace App\Domain\PlatformBilling\Actions;

use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\ControlPlane\Models\Plan;
use App\Domain\PlatformBilling\Support\BillingEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class StagePlanVersion
{
    /**
     * @return array{version:object,replayed:bool}
     */
    public function handle(User $actor, string $planId, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.billing.plans.request');

        return DB::transaction(function () use ($actor, $planId, $input): array {
            $plan = Plan::query()->whereKey($planId)->lockForUpdate()->firstOrFail();
            $checksum = BillingEvidence::checksum([
                'plan_id' => $plan->getKey(),
                'currency' => $input['currency'],
                'billing_cycle' => $input['billing_cycle'],
                'price_minor' => $input['price_minor'],
                'tax_behavior' => $input['tax_behavior'],
                'entitlements' => array_values(array_unique($input['entitlements'])),
                'limits' => $input['limits'],
            ]);
            $existing = DB::table('plan_versions')
                ->where('version_key', $input['version_key'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->content_checksum !== $checksum || $existing->plan_id !== $plan->getKey()) {
                    throw ValidationException::withMessages([
                        'version_key' => 'Plan version key was replayed with different commercial content.',
                    ]);
                }

                return ['version' => $existing, 'replayed' => true];
            }

            $versionNumber = ((int) DB::table('plan_versions')
                ->where('plan_id', $plan->getKey())
                ->max('version')) + 1;
            $id = (string) Str::uuid7();
            $now = now();

            DB::table('plan_versions')->insert([
                'id' => $id,
                'plan_id' => $plan->getKey(),
                'version_key' => $input['version_key'],
                'version' => $versionNumber,
                'status' => 'draft',
                'currency' => strtoupper($input['currency']),
                'billing_cycle' => $input['billing_cycle'],
                'price_minor' => $input['price_minor'],
                'tax_behavior' => $input['tax_behavior'],
                'entitlements' => json_encode(array_values(array_unique($input['entitlements'])), JSON_THROW_ON_ERROR),
                'limits' => json_encode($input['limits'], JSON_THROW_ON_ERROR),
                'requested_by_hash' => BillingEvidence::actorHash($actor),
                'content_checksum' => $checksum,
                'effective_at' => $input['effective_at'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            AuditEvent::query()->create([
                'actor_id' => $actor->getKey(),
                'action' => 'platform.billing.plan_version.staged',
                'aggregate_type' => 'plan_version',
                'aggregate_id' => $id,
                'after' => [
                    'plan_code' => $plan->code,
                    'version' => $versionNumber,
                    'content_checksum' => $checksum,
                ],
                'occurred_at' => $now,
            ]);

            return [
                'version' => DB::table('plan_versions')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
