<?php

namespace App\Http\Middleware;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Identity\Models\TenantSupportSession;
use App\Support\Tenancy\TenantSupportAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireTenantAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null, Response::HTTP_UNAUTHORIZED);

        if ($user->platform_role === 'platform_super_admin') {
            abort_unless(
                $user->isPlatformOperatorReady() && $user->tokenCan('platform:operator'),
                Response::HTTP_FORBIDDEN,
                'A verified platform-operator token is required.',
            );
            $plainToken = $request->header('X-Support-Session');
            abort_unless(is_string($plainToken) && strlen($plainToken) >= 32, Response::HTTP_FORBIDDEN, 'A tenant-approved support session is required.');

            $requiredScope = $request->isMethodSafe() ? 'tenant.read' : 'tenant.write';
            $session = TenantSupportSession::query()
                ->where('tenant_id', app(TenantContext::class)->tenantId())
                ->where('session_token_hash', hash('sha256', $plainToken))
                ->where('status', 'active')
                ->where('starts_at', '<=', now())
                ->where('expires_at', '>', now())
                ->first();

            abort_unless(
                $session && (in_array('*', $session->scopes, true) || in_array($requiredScope, $session->scopes, true)),
                Response::HTTP_FORBIDDEN,
                'The support session is expired or does not permit this operation.',
            );

            app(TenantSupportAccess::class)->approve(app(TenantContext::class)->tenantId());

            return $next($request);
        }

        abort_unless(
            $user->tokenCan('tenant:'.app(TenantContext::class)->tenantId()),
            Response::HTTP_FORBIDDEN,
            'The access token is not bound to this tenant.',
        );

        $membership = TenantMembership::query()
            ->where('tenant_id', app(TenantContext::class)->tenantId())
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->first();

        abort_unless($membership !== null, Response::HTTP_FORBIDDEN, 'An active tenant membership is required.');
        abort_if(
            $membership->mfa_required_at !== null && $membership->mfa_verified_at === null,
            Response::HTTP_FORBIDDEN,
            'MFA verification is required for this membership.',
        );

        return $next($request);
    }
}
