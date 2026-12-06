<?php

use App\Core\Providers\CoreServiceProvider;
use App\Core\Providers\ModuleServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;

return [
    AppServiceProvider::class,
    CoreServiceProvider::class,
    ModuleServiceProvider::class,
    AdminPanelProvider::class,
];
