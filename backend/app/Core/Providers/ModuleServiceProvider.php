<?php

namespace App\Core\Providers;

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
 * Optional modules listed in config/pos.php "modules" are skipped when disabled.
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
        foreach ($this->enabled as $module) {
            $path = app_path("Modules/{$module}");

            if (is_dir("{$path}/Database/Migrations")) {
                $this->loadMigrationsFrom("{$path}/Database/Migrations");
            }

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
        $base = app_path('Modules');

        if (! is_dir($base)) {
            return [];
        }

        $toggles = config('pos.modules', []);
        $modules = [];

        foreach (scandir($base) ?: [] as $entry) {
            if ($entry[0] === '.' || ! is_dir("{$base}/{$entry}")) {
                continue;
            }

            // Not listed in config = core module, always on.
            if (array_key_exists($entry, $toggles) && ! $toggles[$entry]) {
                continue;
            }

            $modules[] = $entry;
        }

        return $modules;
    }
}
