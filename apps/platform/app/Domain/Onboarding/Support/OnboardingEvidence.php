<?php

namespace App\Domain\Onboarding\Support;

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;

final class OnboardingEvidence
{
    /** @param array<mixed> $payload */
    public static function checksum(array $payload): string
    {
        ksort($payload);

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public static function actorHash(User $actor): string
    {
        return hash('sha256', app(TenantContext::class)->tenantId().':'.$actor->getKey());
    }
}
