<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\InventoryItem;
use App\Domain\Operations\Models\InventoryMovement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RecordInventoryMovement
{
    /** @param array<string, mixed> $input
     * @return array{movement:InventoryMovement,replayed:bool}
     */
    public function handle(User $actor, InventoryItem $item, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.inventory.movements.post');

        return DB::transaction(function () use ($actor, $input, $item): array {
            $existing = InventoryMovement::query()
                ->where('movement_key', $input['movement_key'])
                ->lockForUpdate()
                ->first();
            if ($existing) {
                return ['movement' => $existing, 'replayed' => true];
            }

            $locked = InventoryItem::query()->lockForUpdate()->findOrFail($item->getKey());
            $quantity = (int) $input['quantity'];
            $delta = in_array($input['movement_type'], ['receipt', 'return', 'positive_adjustment'], true)
                ? $quantity
                : -$quantity;
            $balanceAfter = (int) $locked->quantity_on_hand + $delta;
            if ($balanceAfter < 0) {
                throw ValidationException::withMessages(['quantity' => 'Inventory movement cannot create negative stock.']);
            }

            $movement = InventoryMovement::query()->create([
                'inventory_item_id' => $locked->getKey(),
                'movement_key' => $input['movement_key'],
                'movement_type' => $input['movement_type'],
                'quantity' => $quantity,
                'balance_after' => $balanceAfter,
                'purpose_code' => $input['purpose_code'],
                'custodian_type' => $input['custodian_type'] ?? null,
                'custodian_id' => $input['custodian_id'] ?? null,
                'evidence_checksum' => $input['evidence_checksum'],
                'posted_by' => $actor->getKey(),
                'posted_at' => $input['posted_at'] ?? now(),
            ]);
            $locked->update(['quantity_on_hand' => $balanceAfter]);

            AuditEvent::query()->create([
                'tenant_id' => app(TenantContext::class)->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.inventory.movement_posted',
                'aggregate_type' => 'inventory_movement',
                'aggregate_id' => $movement->getKey(),
                'after' => [
                    'item_code' => $locked->item_code,
                    'movement_type' => $movement->movement_type,
                    'quantity' => $quantity,
                    'balance_after' => $balanceAfter,
                ],
                'metadata' => ['movement_key_hash' => hash('sha256', $input['movement_key'])],
                'occurred_at' => now(),
            ]);

            return ['movement' => $movement, 'replayed' => false];
        }, attempts: 3);
    }
}
