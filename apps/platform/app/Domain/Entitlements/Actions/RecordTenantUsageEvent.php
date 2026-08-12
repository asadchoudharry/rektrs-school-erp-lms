<?php

namespace App\Domain\Entitlements\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordTenantUsageEvent
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /** @return array{event:object,replayed:bool} */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('platform.entitlements.usage.record');
        $tenantId = $this->tenantContext->tenantId();

        return DB::transaction(function () use ($actor, $tenantId, $input): array {
            $eventKeyHash = hash('sha256', $input['event_key']);
            $existing = DB::table('tenant_usage_meter_events')
                ->where('tenant_id', $tenantId)
                ->where('event_key_hash', $eventKeyHash)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                if ($existing->source_checksum !== $input['source_checksum']) {
                    throw ValidationException::withMessages([
                        'event_key' => 'Usage event key was replayed with different evidence.',
                    ]);
                }

                return ['event' => $existing, 'replayed' => true];
            }

            $entitlement = DB::table('feature_entitlements')
                ->where('tenant_id', $tenantId)
                ->where('feature_key', $input['feature_key'])
                ->lockForUpdate()
                ->first();
            abort_unless($entitlement && $entitlement->enabled, 403, 'Feature is not entitled.');

            $limits = json_decode((string) ($entitlement->limits ?? '{}'), true, flags: JSON_THROW_ON_ERROR);
            $limit = $limits[$input['meter_key']] ?? null;
            if (! is_int($limit) || $limit < 1) {
                throw ValidationException::withMessages([
                    'meter_key' => 'The meter is not configured by the server entitlement policy.',
                ]);
            }

            $priorQuantity = (int) DB::table('tenant_usage_meter_events')
                ->where('tenant_id', $tenantId)
                ->where('meter_key', $input['meter_key'])
                ->where('window_starts_at', $input['window_starts_at'])
                ->where('window_ends_at', $input['window_ends_at'])
                ->lockForUpdate()
                ->sum('quantity');
            $aggregate = $priorQuantity + (int) $input['quantity'];
            $decision = $aggregate <= $limit ? 'within_limit' : 'limit_exceeded';
            $id = (string) Str::uuid7();

            DB::table('tenant_usage_meter_events')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'feature_key' => $input['feature_key'],
                'meter_key' => $input['meter_key'],
                'event_key_hash' => $eventKeyHash,
                'quantity' => $input['quantity'],
                'aggregate_quantity' => $aggregate,
                'limit_quantity' => $limit,
                'decision' => $decision,
                'source_checksum' => $input['source_checksum'],
                'window_starts_at' => $input['window_starts_at'],
                'window_ends_at' => $input['window_ends_at'],
                'observed_at' => $input['observed_at'],
                'created_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'platform.entitlements.usage.recorded',
                'aggregate_type' => 'tenant_usage_meter_event',
                'aggregate_id' => $id,
                'after' => [
                    'feature_key' => $input['feature_key'],
                    'meter_key' => $input['meter_key'],
                    'aggregate_quantity' => $aggregate,
                    'limit_quantity' => $limit,
                    'decision' => $decision,
                ],
                'occurred_at' => now(),
            ]);

            return [
                'event' => DB::table('tenant_usage_meter_events')->where('id', $id)->first(),
                'replayed' => false,
            ];
        }, attempts: 3);
    }
}
