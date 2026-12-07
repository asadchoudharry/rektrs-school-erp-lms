<?php

namespace App\Http\Middleware;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Identity\Models\TenantMembership;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireTenantMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null, Response::HTTP_UNAUTHORIZED);
        abort_unless(
            $user->tokenCan('tenant:'.app(TenantContext::class)->tenantId()),
            Response::HTTP_FORBIDDEN,
            'The access token is not bound to this tenant.',
        );

        $membership = TenantMembership::query()
            ->where('tenant_id', app(TenantContext::class)->tenantId())
            ->where('user_id', $user->getKey())
            ->whereIn('status', ['active', 'pending_mfa'])
            ->first();

        abort_unless(
            $membership !== null,
            Response::HTTP_FORBIDDEN,
            'An accepted tenant membership is required.',
        );

        return $next($request);
    }
}
