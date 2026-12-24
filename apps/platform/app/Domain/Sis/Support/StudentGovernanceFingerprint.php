<?php

namespace App\Domain\Sis\Support;

final class StudentGovernanceFingerprint
{
    /** @param array<string, mixed> $input */
    public static function make(string $scope, string $tenantId, array $input): string
    {
        $normalized = self::normalize($input);

        return hash('sha256', json_encode([
            'scope' => $scope,
            'tenant_id' => $tenantId,
            'input' => $normalized,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private static function normalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return is_string($value) ? trim($value) : $value;
        }
        if (array_is_list($value)) {
            $normalized = array_map(self::normalize(...), $value);
            sort($normalized);

            return $normalized;
        }
        ksort($value, SORT_STRING);

        return array_map(self::normalize(...), $value);
    }
}
