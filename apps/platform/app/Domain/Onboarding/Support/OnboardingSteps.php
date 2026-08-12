<?php

namespace App\Domain\Onboarding\Support;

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

    public static function isRequired(string $step): bool
    {
        return in_array($step, self::REQUIRED, true);
    }
}
