<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\InventoryItem;
use App\Domain\Operations\Models\InventoryMovement;
use App\Models\User;
use Carbon\CarbonImmutable;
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
        $tenantId = app(TenantContext::class)->tenantId();
        $key = trim((string) $input['movement_key']);
        $requestChecksum = $this->requestChecksum([
            'tenant_id' => $tenantId,
            'inventory_item_id' => (string) $item->getKey(),
            'actor_id' => (string) $actor->getKey(),
            'input' => $input,
        ]);

        return DB::transaction(function () use ($actor, $input, $item, $key, $requestChecksum, $tenantId): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["operations-inventory:{$tenantId}:{$key}"],
            );

            $existing = InventoryMovement::query()
                ->where('movement_key', $key)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if ($this->receiptMatches(
                    tenantId: $tenantId,
                    action: 'operations.inventory.movement_posted',
                    aggregateId: (string) $existing->getKey(),
                    actorId: (string) $actor->getKey(),
                    requestChecksum: $requestChecksum,
                ) || $this->legacyReplayMatches($existing, $item, $actor, $input, $key, $tenantId)) {
                    return ['movement' => $existing, 'replayed' => true];
                }

                throw ValidationException::withMessages([
                    'movement_key' => 'Inventory movement replay does not match the original item, actor or evidence.',
                ]);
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
                'movement_key' => $key,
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
                'tenant_id' => $tenantId,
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
                'metadata' => [
                    'movement_key_hash' => hash('sha256', $key),
                    'request_checksum' => $requestChecksum,
                ],
                'occurred_at' => now(),
            ]);

            return ['movement' => $movement, 'replayed' => false];
        }, attempts: 3);
    }

    private function receiptMatches(
        string $tenantId,
        string $action,
        string $aggregateId,
        string $actorId,
        string $requestChecksum,
    ): bool {
        $receipt = AuditEvent::query()
            ->where('tenant_id', $tenantId)
            ->where('action', $action)
            ->where('aggregate_id', $aggregateId)
            ->where('actor_id', $actorId)
            ->orderByDesc('occurred_at')
            ->first();
        $metadata = $receipt?->getAttribute('metadata');
        $recorded = is_array($metadata) ? ($metadata['request_checksum'] ?? null) : null;

        return is_string($recorded) && hash_equals($recorded, $requestChecksum);
    }

    /** @param array<string, mixed> $input */
    private function legacyReplayMatches(
        InventoryMovement $existing,
        InventoryItem $item,
        User $actor,
        array $input,
        string $key,
        string $tenantId,
    ): bool {
        $receipt = AuditEvent::query()
            ->where('tenant_id', $tenantId)
            ->where('action', 'operations.inventory.movement_posted')
            ->where('aggregate_id', $existing->getKey())
            ->where('actor_id', $actor->getKey())
            ->orderByDesc('occurred_at')
            ->first();
        $metadata = $receipt?->getAttribute('metadata');
        if (! is_array($metadata) || array_key_exists('request_checksum', $metadata)) {
            return false;
        }
        if (! hash_equals((string) ($metadata['movement_key_hash'] ?? ''), hash('sha256', $key))) {
            return false;
        }

        $postedAtMatches = ! array_key_exists('posted_at', $input)
            || $input['posted_at'] === null
            || CarbonImmutable::parse($existing->posted_at)->equalTo(CarbonImmutable::parse((string) $input['posted_at']));

        return (string) $existing->inventory_item_id === (string) $item->getKey()
            && (string) $existing->posted_by === (string) $actor->getKey()
            && (string) $existing->movement_type === (string) $input['movement_type']
            && (int) $existing->quantity === (int) $input['quantity']
            && (string) $existing->purpose_code === (string) $input['purpose_code']
            && (string) ($existing->custodian_type ?? '') === (string) ($input['custodian_type'] ?? '')
            && (string) ($existing->custodian_id ?? '') === (string) ($input['custodian_id'] ?? '')
            && hash_equals((string) $existing->evidence_checksum, (string) $input['evidence_checksum'])
            && $postedAtMatches;
    }

    /** @param array<string, mixed> $payload */
    private function requestChecksum(array $payload): string
    {
        return hash('sha256', json_encode($this->canonicalize($payload), JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
