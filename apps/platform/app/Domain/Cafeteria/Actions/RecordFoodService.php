<?php

namespace App\Domain\Cafeteria\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Cafeteria\Models\CafeteriaOrder;
use App\Domain\Cafeteria\Models\FoodServiceEvent;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class RecordFoodService
{
    /** @return array{event:FoodServiceEvent,replayed:bool} */
    public function serve(User $actor, CafeteriaOrder $order, string $key): array
    {
        Gate::forUser($actor)->authorize('cafeteria.orders.serve');
        if (strlen($key) < 16 || strlen($key) > 180) {
            throw ValidationException::withMessages(['event_key' => 'A valid event key is required.']);
        }
        $c = app(TenantContext::class);
        $tenant = $c->tenantId();
        $institution = $c->institutionId();
        $campus = $c->campusId();
        $hash = hash('sha256', implode('|', [$tenant, $institution, $campus, $order->getKey(), $key]));
        $fp = hash('sha256', implode('|', [$tenant, $institution, $campus, $order->getKey(), $actor->getKey(), 'served']));

        return DB::transaction(function () use ($actor, $order, $tenant, $institution, $campus, $hash, $fp): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['cafeteria-service:'.$hash]);
            $old = FoodServiceEvent::query()->where('event_key_hash', $hash)->lockForUpdate()->first();
            if ($old) {
                if (! hash_equals($old->request_fingerprint, $fp)) {
                    throw ValidationException::withMessages(['event_key' => 'Service replay differs.']);
                }

                    return ['event' => $old, 'replayed' => true];
            }
            $locked = CafeteriaOrder::query()->where('institution_id', $institution)->where('campus_id', $campus)->lockForUpdate()->find($order->getKey());
            if (! $locked || $locked->status !== 'placed') {
                throw ValidationException::withMessages(['order' => 'Only a placed order in this campus can be served.']);
            }
            $event = FoodServiceEvent::query()->create(['id' => (string) Str::uuid7(), 'cafeteria_order_id' => $locked->getKey(), 'student_id' => $locked->student_id, 'event_type' => 'served', 'event_key_hash' => $hash, 'request_fingerprint' => $fp, 'recorded_by' => $actor->getKey(), 'served_at' => now()]);
            $locked->forceFill(['status' => 'served'])->save();
            AuditEvent::query()->create(['tenant_id' => $tenant, 'actor_id' => $actor->getKey(), 'action' => 'cafeteria.food_service.served', 'aggregate_type' => 'cafeteria_order', 'aggregate_id' => $locked->getKey(), 'after' => ['food_service_event_id' => $event->getKey()], 'metadata' => ['event_key_hash' => $hash], 'occurred_at' => now()]);

            return ['event' => $event, 'replayed' => false];
        }, attempts: 3);
    }
}
