<?php

namespace App\Domain\PlatformSecurity\Support;

use Illuminate\Validation\ValidationException;

final class SecurityPolicyCatalog
{
    public const RIGHTS_REQUEST_TYPES = [
        'access',
        'export',
        'correct',
        'delete',
        'restrict',
        'object',
    ];

    public const KEY_SCOPES = [
        'tenant_data',
        'object_storage',
        'session_signing',
        'provider_secrets',
        'backup',
    ];

    public const FINDING_TRANSITIONS = [
        'open' => ['triaged'],
        'triaged' => ['mitigated', 'risk_accepted'],
        'mitigated' => ['resolved'],
        'risk_accepted' => ['resolved'],
        'resolved' => [],
    ];

    public static function assertFindingTransition(string $from, string $to): void
    {
        if (! in_array($to, self::FINDING_TRANSITIONS[$from] ?? [], true)) {
            throw ValidationException::withMessages([
                'transition' => "Security finding cannot transition from {$from} to {$to}.",
            ]);
        }
    }
}
