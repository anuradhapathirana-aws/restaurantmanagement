<?php

namespace App\Modules\Menu;

use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuCategory;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\ModifierGroup;
use App\Modules\Menu\Models\Station;
use App\Modules\Menu\Models\TaxRate;
use App\Modules\Menu\Policies\MenuPolicy;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** The menu: Admin → Menu (dishes, categories, options, buffet sessions) and the terminal's menu cache (F2, F4). */
final class MenuServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([BuffetSession::class, MenuCategory::class, MenuItem::class, ModifierGroup::class, Station::class, TaxRate::class] as $model) {
            Gate::policy($model, MenuPolicy::class);
        }

        // Inventory's recipes name what they belong to (recipes.recipeable_type).
        Relation::morphMap(['menu_item' => MenuItem::class, 'modifier' => Modifier::class]);
    }
}
