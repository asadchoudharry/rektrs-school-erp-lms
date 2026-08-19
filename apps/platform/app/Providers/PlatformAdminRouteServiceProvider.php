<?php

namespace App\Providers;

use App\Http\Controllers\Api\V1\Platform\PlatformQueryController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class PlatformAdminRouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::prefix('api/v1/platform')
            ->middleware(['api', 'auth:sanctum', 'platform.operator'])
            ->group(function (): void {
                Route::get('overview', [PlatformQueryController::class, 'overview'])
                    ->name('api.v1.platform.overview.show');
                Route::get('tenants', [PlatformQueryController::class, 'tenants'])
                    ->name('api.v1.platform.tenants.index');
                Route::get('tenants/{tenant}', [PlatformQueryController::class, 'tenant'])
                    ->whereUuid('tenant')
                    ->name('api.v1.platform.tenants.show');
                Route::get('plans', [PlatformQueryController::class, 'plans'])
                    ->name('api.v1.platform.plans.index');
            });
    }
}
