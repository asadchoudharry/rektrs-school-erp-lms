<?php

namespace App\Domain\Authentication\Support;

use App\Domain\Authentication\Models\AuthenticationEvent;
use App\Models\User;
use Illuminate\Support\Str;

final class AuthenticationAudit
{
    /**
     * @param  array<string, bool|int|string|null>  $metadata
     */
    public function record(
        string $eventType,
        string $outcome,
        string $email,
        ?User $user = null,
        ?string $tenantId = null,
        int|string|null $tokenId = null,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        array $metadata = [],
    ): AuthenticationEvent {
        return AuthenticationEvent::query()->create([
            'tenant_context_id' => $tenantId,
            'user_id' => $user?->getKey(),
            'personal_access_token_id' => $tokenId,
            'event_type' => $eventType,
            'outcome' => $outcome,
            'email_hash' => hash('sha256', Str::lower(trim($email))),
            'ip_hash' => $this->contextHash($ipAddress),
            'user_agent_hash' => $this->contextHash($userAgent),
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }

    private function contextHash(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $key = (string) config('app.key');

        return hash_hmac('sha256', $value, $key);
    }
}
