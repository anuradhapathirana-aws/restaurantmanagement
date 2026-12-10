<?php

namespace App\Modules\Inventory;

use App\Core\Settings\SettingsCatalogue;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Policies\InventoryMasterPolicy;
use App\Modules\Inventory\Settings\InventorySettings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * Inventory (optional, licensed add-on; inventory-plan.md): stock items, locations, the stock
 * ledger and its documents, retail stock taken on Send (F14). Loaded only while the module is on;
 * its migrations always run.
 */
final class InventoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->extend(SettingsCatalogue::class, function (SettingsCatalogue $catalogue): SettingsCatalogue {
            $catalogue->register(new InventorySettings);

            return $catalogue;
        });
    }

    public function boot(): void
    {
        foreach ([Unit::class, StockCategory::class, StockItem::class, StockLocation::class, Department::class, Supplier::class, StockMovement::class] as $model) {
            Gate::policy($model, InventoryMasterPolicy::class);
        }
    }
}
