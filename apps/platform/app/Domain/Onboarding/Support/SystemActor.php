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
        $actorId = (string) config('onboarding.system_actor_id');
        abort_unless(Str::isUuid($actorId), 403);
        $actor = self::resolve($actorId);
        self::$current = $actor;

        try {
            return $callback($actor);
        } finally {
            self::$current = null;
        }
    }

    private static function resolve(string $actorId): User
    {
        $email = 'onboarding-automation+'.Str::lower($actorId).'@service.invalid';
        $actor = User::query()->whereKey($actorId)->first();
        $byEmail = User::query()->where('email', $email)->first();
        if ($actor !== null && $byEmail !== null) {
            abort_unless($actor->getKey() === $byEmail->getKey(), 403);
        }
        $actor ??= $byEmail ?? User::query()->firstOrCreate(['email' => $email], [
            'name' => 'Onboarding automation',
            'password' => Str::random(96),
            'platform_role' => 'platform_system',
            'status' => 'active',
        ]);
        abort_unless($actor->platform_role === 'platform_system' && $actor->email_verified_at === null && $actor->status === 'active', 403);

        return $actor;
    }
}
