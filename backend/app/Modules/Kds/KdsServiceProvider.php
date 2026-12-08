<?php

namespace App\Modules\Kds;

use App\Modules\Kds\Http\Middleware\EnsureKitchenScreen;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

/** Kds (optional): the kitchen and bar screens' endpoints and ticket steps. Off: tickets only print. */
final class KdsServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        $router->aliasMiddleware('kitchen_screen', EnsureKitchenScreen::class);
    }
}
