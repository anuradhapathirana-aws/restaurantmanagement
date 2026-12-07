<?php

namespace App\Modules\Auth;

use App\Core\Terminals\CurrentTerminal;
use App\Models\User;
use App\Modules\Auth\Http\Middleware\AuthenticateStaff;
use App\Modules\Auth\Policies\StaffPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** PIN sign-in on terminals and Admin → Staff (F1). */
final class AuthServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        Gate::policy(User::class, StaffPolicy::class);

        $router->aliasMiddleware('staff', AuthenticateStaff::class);

        // Requests per terminal and per address, on top of the per-person lockout (SignInWithPin).
        RateLimiter::for('pin-sign-in', fn (Request $request): array => [
            Limit::perMinute(30)->by('pin-sign-in:terminal:'.CurrentTerminal::from($request)?->getKey()),
            Limit::perMinute(60)->by('pin-sign-in:ip:'.$request->ip()),
        ]);
    }
}
