<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\PlatformPanelProvider;
use App\Providers\PlatformAdminRouteServiceProvider;

return [
    AppServiceProvider::class,
    PlatformPanelProvider::class,
    PlatformAdminRouteServiceProvider::class,
];
