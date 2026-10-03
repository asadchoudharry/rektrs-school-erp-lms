<?php

use App\Console\Commands\BootstrapPlatformOwner;
use App\Console\Commands\MigrateSisAcademicStructure;
use App\Console\Commands\MigrateSisPii;
use App\Console\Commands\ReconcileSisPii;
use App\Console\Commands\VerifyRuntimeWorker;
use App\Http\Middleware\RequireInvitationAccess;
use App\Http\Middleware\RequirePlatformOperator;
use App\Http\Middleware\RequireTenantAccess;
use App\Http\Middleware\RequireTenantMembership;
use App\Http\Middleware\ResolveTenantContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        BootstrapPlatformOwner::class,
        MigrateSisAcademicStructure::class,
        MigrateSisPii::class,
        ReconcileSisPii::class,
        VerifyRuntimeWorker::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant.context' => ResolveTenantContext::class,
            'tenant.access' => RequireTenantAccess::class,
            'tenant.invitation' => RequireInvitationAccess::class,
            'tenant.membership' => RequireTenantMembership::class,
            'platform.operator' => RequirePlatformOperator::class,
        ]);
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            ResolveTenantContext::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
