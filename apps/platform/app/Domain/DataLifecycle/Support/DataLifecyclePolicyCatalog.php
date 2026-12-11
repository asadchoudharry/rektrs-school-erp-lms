<?php

namespace App\Domain\DataLifecycle\Support;

use Illuminate\Validation\ValidationException;

final class DataLifecyclePolicyCatalog
{
    public const DATA_REGIONS = ['pk', 'ksa', 'uae', 'eu', 'uk', 'us'];

    public const DATASETS = [
        'identity',
        'academics',
        'finance',
        'learning',
        'communications',
        'operations',
        'analytics',
        'audit',
    ];

    public const REQUEST_TYPES = ['access', 'correction', 'erasure', 'portability', 'restriction'];

    public const JURISDICTIONS = ['pk', 'ksa', 'uae', 'gdpr', 'uk_gdpr', 'coppa'];

    public const RETENTION_MIN_DAYS = 1;

    public const RETENTION_MAX_DAYS = 3650;

    public const EXPORT_MAX_HOURS = 72;

    public static function assertRetentionRules(array $rules): void
    {
        if ($rules === [] || count($rules) > count(self::DATASETS)) {
            throw ValidationException::withMessages([
                'retention_rules' => 'At least one bounded allowlisted retention rule is required.',
            ]);
        }
        foreach ($rules as $dataset => $days) {
            if (
                ! in_array($dataset, self::DATASETS, true)
                || ! is_int($days)
                || $days < self::RETENTION_MIN_DAYS
                || $days > self::RETENTION_MAX_DAYS
            ) {
                throw ValidationException::withMessages([
                    'retention_rules' => 'Retention rules must use allowlisted datasets and bounded integer days.',
                ]);
            }
        }
    }

    public static function assertDatasetScopes(array $scopes): void
    {
        if ($scopes === [] || array_diff($scopes, self::DATASETS) !== []) {
            throw ValidationException::withMessages([
                'dataset_scopes' => 'Exports require one or more allowlisted dataset scopes.',
            ]);
        }
    }
}
