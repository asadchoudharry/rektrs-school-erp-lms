<?php

namespace App\Domain\Onboarding\Support;

use App\Models\User;
use Closure;
use Illuminate\Support\Str;

final class SystemActor
{
    private static ?User $current = null;

    public static function allows(User $actor, string $ability): bool
    {
        return config('onboarding.self_service') && self::$current === $actor
            && $actor->platform_role === 'platform_system'
            && in_array($ability, ['platform.tenants.create', 'platform.onboarding.manage', 'platform.onboarding.approve'], true);
    }

    public static function run(Closure $callback): mixed
    {
        abort_unless(config('onboarding.self_service') && self::$current === null, 403);
        $actor = User::query()->firstOrCreate(['email' => 'onboarding-system@internal.invalid'], [
            'name' => 'Onboarding automation', 'password' => Str::random(96),
            'platform_role' => 'platform_system', 'status' => 'active',
        ]);
        abort_unless($actor->platform_role === 'platform_system' && $actor->email_verified_at === null, 403);
        self::$current = $actor;

        try {
            return $callback($actor);
        } finally {
            self::$current = null;
        }
    }
}
