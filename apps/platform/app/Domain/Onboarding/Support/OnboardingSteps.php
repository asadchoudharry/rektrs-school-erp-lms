<?php

namespace App\Domain\Onboarding\Support;

use Illuminate\Validation\ValidationException;

final class OnboardingSteps
{
    /** @var list<string> */
    public const REQUIRED = [
        'organization',
        'region_locale',
        'commercial_contract',
        'owner_identity',
        'academic_setup',
        'import_rehearsal',
        'launch_readiness',
    ];

    /** @var list<string> */
    public const FRESH_START = [
        'organization',
        'region_locale',
        'commercial_contract',
        'fresh_database',
        'owner_identity',
        'academic_setup',
        'launch_readiness',
    ];

    /** @return list<string> */
    public static function requiredFor(string $mode): array
    {
        return match ($mode) {
            'fresh_start' => self::FRESH_START,
            'legacy_import' => self::REQUIRED,
            default => throw ValidationException::withMessages(['data_setup_mode' => 'Unknown school setup mode.']),
        };
    }

    public static function isRequired(string $step, string $mode = 'legacy_import'): bool
    {
        return in_array($step, self::requiredFor($mode), true);
    }
}
