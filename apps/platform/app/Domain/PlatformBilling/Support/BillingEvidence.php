<?php

namespace App\Domain\PlatformBilling\Support;

use App\Models\User;
use JsonException;

final class BillingEvidence
{
    public static function actorHash(User $actor): string
    {
        return hash('sha256', (string) $actor->getAuthIdentifier());
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws JsonException
     */
    public static function checksum(array $payload): string
    {
        return hash(
            'sha256',
            json_encode(self::normalize($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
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
