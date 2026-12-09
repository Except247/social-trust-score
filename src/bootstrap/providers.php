<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    App\Providers\AiServiceProvider::class,
    App\Providers\SocialServiceProvider::class,
    App\Providers\ClaimServiceProvider::class,
];
