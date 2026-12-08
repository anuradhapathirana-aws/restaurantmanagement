<?php

namespace App\Core\Providers;

use App\Core\Catalog\CatalogVersions;
use App\Core\Console\Commands\IssueTerminalTokenCommand;
use App\Core\Http\Middleware\AuthenticateTerminal;
use App\Core\Http\Middleware\EnsureIdempotency;
use App\Core\Licensing\LicenceVerifier;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\ScheduledChange;
use App\Core\Models\Terminal;
use App\Core\Policies\OutletPolicy;
use App\Core\Policies\PrinterPolicy;
use App\Core\Policies\ScheduledChangePolicy;
use App\Core\Policies\TerminalPolicy;
use App\Core\Settings\Catalogue;
use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingsCatalogue;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The core every module stands on (F0): licence and module gate, settings, terminals,
 * numbering, idempotency. Registered before ModuleServiceProvider, which uses the gate.
 */
final class CoreServiceProvider extends ServiceProvider
{
    /** @var list<class-string<SettingGroup>> */
    private const CORE_SETTING_GROUPS = [
        Catalogue\BusinessSettings::class,
        Catalogue\LocaleSettings::class,
        Catalogue\MoneySettings::class,
        Catalogue\TaxSettings::class,
        Catalogue\DiscountSettings::class,
        Catalogue\OrderSettings::class,
        Catalogue\KitchenSettings::class,
        Catalogue\ReceiptSettings::class,
        Catalogue\CashupSettings::class,
        Catalogue\SecuritySettings::class,
        Catalogue\PrivacySettings::class,
        Catalogue\DeviceSettings::class,
    ];

    public function register(): void
    {
        $this->app->singleton(Modules::class, fn (): Modules => new Modules(
            flags: (array) config('pos.modules', []),
            licence: (new LicenceVerifier(
                (string) config('pos.licence.path'),
                config('pos.licence.public_key'),
            ))->check(),
            allowUnlicensed: $this->app->environment((array) config('pos.licence.allow_unlicensed_in', [])),
        ));

        $this->app->singleton(SettingsCatalogue::class, function (): SettingsCatalogue {
            $catalogue = new SettingsCatalogue;
            foreach (self::CORE_SETTING_GROUPS as $group) {
                $catalogue->register(new $group);
            }

            return $catalogue;
        });

        $this->app->singleton(CatalogVersions::class);
    }

    public function boot(Router $router): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->loadMigrationsFrom(app_path('Core/Database/Migrations'));

        // Core models live outside app/Models, so Laravel can't discover their policies.
        Gate::policy(Outlet::class, OutletPolicy::class);
        Gate::policy(Terminal::class, TerminalPolicy::class);
        Gate::policy(Printer::class, PrinterPolicy::class);
        Gate::policy(ScheduledChange::class, ScheduledChangePolicy::class);

        $router->aliasMiddleware('terminal', AuthenticateTerminal::class);
        $router->aliasMiddleware('idempotent', EnsureIdempotency::class);

        // Per device, and for the whole server: guessing from many addresses is slowed too.
        RateLimiter::for('terminal-pairing', fn (Request $request): array => [
            Limit::perMinute(5)->by((string) $request->ip()),
            Limit::perMinute(30)->by('terminal-pairing:all'),
        ]);

        Route::prefix('api')->middleware('api')->group(app_path('Core/Routes/api.php'));

        if ($this->app->runningInConsole()) {
            $this->commands([IssueTerminalTokenCommand::class]);
        }
    }
}
