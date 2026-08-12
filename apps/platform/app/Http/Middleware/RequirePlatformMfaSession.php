<?php

namespace App\Http\Middleware;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequirePlatformMfaSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isPlatformOperatorReady(), Response::HTTP_FORBIDDEN);

        $verifiedUserId = $request->session()->get('platform_mfa_user_id');
        $verifiedAt = $request->session()->get('platform_mfa_verified_at');
        $fresh = is_string($verifiedAt)
            && CarbonImmutable::parse($verifiedAt)->isAfter(
                now()->subMinutes((int) config('auth.platform_mfa_session_minutes', 15)),
            );

        if (! hash_equals((string) $user->getKey(), (string) $verifiedUserId) || ! $fresh) {
            return redirect()->route('platform.mfa.challenge');
        }

        return $next($request);
    }
}
