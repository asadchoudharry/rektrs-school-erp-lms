<?php

namespace App\Providers;

use App\Http\Controllers\Api\V1\Learning\LmsWorkspaceContextController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class LmsWorkspaceRouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::prefix('api/v1/lms')
            ->middleware(['api', 'auth:sanctum', 'tenant.context', 'tenant.access'])
            ->group(function (): void {
                Route::get('workspace-context', LmsWorkspaceContextController::class)
                    ->name('api.v1.lms.workspace-context.show');
            });
    }
}
