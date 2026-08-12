<?php

namespace App\Http\Middleware;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\Tenant;
use App\Support\Tenancy\PostgresTenantScope;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PostgresTenantScope $databaseScope,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->header('X-Tenant-ID');

        abort_unless(
            is_string($tenantId) && Str::isUuid($tenantId),
            Response::HTTP_BAD_REQUEST,
            'A valid tenant context is required.',
        );

        $tenant = Tenant::query()
            ->whereKey($tenantId)
            ->where('status', 'active')
            ->firstOrFail();

        $this->context->initialize(
            tenantId: $tenant->getKey(),
            institutionId: $request->header('X-Institution-ID'),
            campusId: $request->header('X-Campus-ID'),
            academicSessionId: $request->header('X-Academic-Session-ID'),
        );

        $this->databaseScope->activate($tenant->getKey());

        try {
            return $next($request);
        } finally {
            $this->databaseScope->clear();
            $this->context->clear();
        }
    }
}
