<?php

namespace App\Domain\Sis\Support;

final class StudentProfileCorrectionFingerprint
{
    public static function make(string $tenantId, string $studentId, array $input): string
    {
        return hash('sha256', json_encode([
            'operation' => 'sis.student.profile-correction.v1',
            'tenant_id' => $tenantId,
            'student_id' => $studentId,
            'input' => self::canonicalize($input),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    private static function canonicalize(array $value): array
    {
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::canonicalize($item);
            }
        }

        return $value;
    }
}
