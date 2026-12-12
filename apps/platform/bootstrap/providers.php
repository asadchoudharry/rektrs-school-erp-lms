<?php

use App\Providers\AdmissionsFinanceWorkspaceRouteServiceProvider;
use App\Providers\AccreditationEvidenceRouteServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\PlatformPanelProvider;
use App\Providers\LmsWorkspaceRouteServiceProvider;
use App\Providers\PlatformAdminRouteServiceProvider;
use App\Providers\SchoolContextRouteServiceProvider;

return [
    AppServiceProvider::class,
    PlatformPanelProvider::class,
    PlatformAdminRouteServiceProvider::class,
    SchoolContextRouteServiceProvider::class,
    AdmissionsFinanceWorkspaceRouteServiceProvider::class,
    AccreditationEvidenceRouteServiceProvider::class,
    LmsWorkspaceRouteServiceProvider::class,
];
