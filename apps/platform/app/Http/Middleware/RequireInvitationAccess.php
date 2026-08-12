<?php

namespace App\Http\Middleware;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantInvitation;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class RequireInvitationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $invitation = $request->route('invitation');
        $plainToken = $request->input('invitation_token');

        if (is_string($invitation) && Str::isUuid($invitation)) {
            $invitation = TenantInvitation::query()->find($invitation);
        }

        abort_unless(
            $user !== null
                && $user->tokenCan('tenant:'.app(TenantContext::class)->tenantId())
                && $user->email_verified_at !== null
                && $invitation instanceof TenantInvitation
                && is_string($plainToken)
                && strlen($plainToken) === 64
                && hash_equals($invitation->token_hash, hash('sha256', $plainToken))
                && hash_equals(
                    $invitation->recipient_email_hash,
                    hash('sha256', Str::lower($user->email)),
                )
                && (
                    (
                        $invitation->status === 'pending'
                        && CarbonImmutable::parse(
                            $invitation->getRawOriginal('expires_at'),
                        )->isFuture()
                    )
                    || (
                        $invitation->status === 'accepted'
                        && $invitation->accepted_user_id === $user->getKey()
                    )
                ),
            Response::HTTP_FORBIDDEN,
            'A valid tenant-bound invitation is required.',
        );

        return $next($request);
    }
}
