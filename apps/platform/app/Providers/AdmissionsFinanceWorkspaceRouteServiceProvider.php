<?php

namespace App\Providers;

use App\Http\Controllers\Api\V1\Finance\AdmissionsFinanceWorkspaceContextController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class AdmissionsFinanceWorkspaceRouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Route::prefix('api/v1/finance')
            ->middleware(['api', 'auth:sanctum', 'tenant.context', 'tenant.access'])
            ->group(function (): void {
                Route::get('workspace-context', AdmissionsFinanceWorkspaceContextController::class)
                    ->name('api.v1.finance.workspace-context.show');
            });
    }
}
