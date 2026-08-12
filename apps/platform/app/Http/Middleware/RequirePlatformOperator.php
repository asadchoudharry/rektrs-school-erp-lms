<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequirePlatformOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User
                && $user->isPlatformOperatorReady()
                && $user->tokenCan('platform:operator'),
            Response::HTTP_FORBIDDEN,
            'A verified platform-operator token is required.',
        );

        return $next($request);
    }
}
