<?php

namespace App\Domain\PlatformSecurity\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use JsonException;

final class SecurityEvidence
{
    public static function actorHash(User $actor): string
    {
        return hash('sha256', (string) $actor->getAuthIdentifier());
    }

    public static function referenceHash(string $value): string
    {
        return hash('sha256', mb_strtolower(trim($value)));
    }

    /** @throws JsonException */
    public static function checksum(array $payload): string
    {
        return hash(
            'sha256',
            json_encode(self::normalize($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /** @throws JsonException */
    public static function recordReceipt(
        string $tenantId,
        User $actor,
        string $eventType,
        string $aggregateType,
        string $aggregateId,
        array $after,
        ?array $before = null,
    ): void {
        $actorHash = self::actorHash($actor);
        $beforeChecksum = $before === null ? null : self::checksum($before);
        $afterChecksum = self::checksum($after);
        DB::table('security_audit_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'event_type' => $eventType,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'actor_hash' => $actorHash,
            'before_checksum' => $beforeChecksum,
            'after_checksum' => $afterChecksum,
            'receipt_checksum' => self::checksum([
                'event_type' => $eventType,
                'aggregate_type' => $aggregateType,
                'aggregate_id' => $aggregateId,
                'actor_hash' => $actorHash,
                'before_checksum' => $beforeChecksum,
                'after_checksum' => $afterChecksum,
            ]),
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
    }

    private static function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(self::normalize(...), $value);
        }
        ksort($value);

        return array_map(self::normalize(...), $value);
    }
}
