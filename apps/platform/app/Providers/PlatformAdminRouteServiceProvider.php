<?php

namespace App\Providers;

use App\Http\Controllers\Api\V1\Platform\FreshSchoolSetupController;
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
                Route::post('tenants/{tenant}/fresh-setup/owner-invitations', [FreshSchoolSetupController::class, 'inviteOwner'])
                    ->whereUuid('tenant')->name('api.v1.platform.fresh-setup.owner-invitations.store');
                Route::post('tenants/{tenant}/fresh-setup/academic-configuration', [FreshSchoolSetupController::class, 'configureAcademics'])
                    ->whereUuid('tenant')->name('api.v1.platform.fresh-setup.academics.configure');
                Route::post('tenants/{tenant}/fresh-setup/launch-preflight', [FreshSchoolSetupController::class, 'verifyLaunch'])
                    ->whereUuid('tenant')->name('api.v1.platform.fresh-setup.launch.verify');
                Route::post('tenants/{tenant}/fresh-setup/steps', [FreshSchoolSetupController::class, 'step'])
                    ->whereUuid('tenant')->name('api.v1.platform.fresh-setup.steps.store');
                Route::post('tenants/{tenant}/fresh-setup/activation-requests', [FreshSchoolSetupController::class, 'requestActivation'])
                    ->whereUuid('tenant')->name('api.v1.platform.fresh-setup.activation-requests.store');
                Route::post('tenants/{tenant}/fresh-setup/activation-requests/{activationRequest}/approval', [FreshSchoolSetupController::class, 'approveActivation'])
                    ->whereUuid('tenant')->whereUuid('activationRequest')->name('api.v1.platform.fresh-setup.activation-requests.approve');
            });
    }
}
