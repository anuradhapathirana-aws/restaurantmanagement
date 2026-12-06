<?php

namespace App\Core\Providers;

use App\Core\Licensing\Modules;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Discovers feature modules in app/Modules/<Name> and wires them up.
 *
 * Each module may contain:
 *   - <Name>ServiceProvider.php   registered automatically
 *   - Database/Migrations/        loaded automatically
 *   - Routes/api.php              mounted under /api with the "api" middleware
 *
 * Optional modules listed in config/pos.php "modules" are skipped unless their flag is
 * on AND the licence includes them (Modules::enabled), except for their migrations:
 * every module's tables always exist, so an edition upgrade never needs database work.
 */
class ModuleServiceProvider extends ServiceProvider
{
    /** @var list<string> */
    protected array $enabled = [];

    public function register(): void
    {
        $this->enabled = $this->discoverEnabledModules();

        foreach ($this->enabled as $module) {
            $provider = "App\\Modules\\{$module}\\{$module}ServiceProvider";

            if (class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }

    public function boot(): void
    {
        foreach ($this->discoverModules() as $module) {
            $migrations = app_path("Modules/{$module}/Database/Migrations");

            if (is_dir($migrations)) {
                $this->loadMigrationsFrom($migrations);
            }
        }

        foreach ($this->enabled as $module) {
            $path = app_path("Modules/{$module}");

            if (is_file("{$path}/Routes/api.php")) {
                Route::prefix('api')
                    ->middleware('api')
                    ->group("{$path}/Routes/api.php");
            }
        }
    }

    /**
     * @return list<string>
     */
    protected function discoverEnabledModules(): array
    {
        $modules = $this->app->make(Modules::class);

        // Not listed in config = core module, always on.
        return array_values(array_filter(
            $this->discoverModules(),
            fn (string $module): bool => $modules->isEnabled($module),
        ));
    }

    /**
     * Every module folder in app/Modules, enabled or not.
     *
     * @return list<string>
     */
    protected function discoverModules(): array
    {
        $base = app_path('Modules');

        if (! is_dir($base)) {
            return [];
        }

        $modules = [];

        foreach (scandir($base) ?: [] as $entry) {
            if ($entry[0] !== '.' && is_dir("{$base}/{$entry}")) {
                $modules[] = $entry;
            }
        }

        return $modules;
    }
}
