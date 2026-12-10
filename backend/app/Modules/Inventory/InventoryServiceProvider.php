<?php

namespace App\Modules\Inventory;

use App\Core\Settings\SettingsCatalogue;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\GoodsReceiptLine;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockAdjustmentLine;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferLine;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Policies\GoodsReceiptPolicy;
use App\Modules\Inventory\Policies\InventoryMasterPolicy;
use App\Modules\Inventory\Policies\StockAdjustmentPolicy;
use App\Modules\Inventory\Policies\StockCountPolicy;
use App\Modules\Inventory\Policies\StockTransferPolicy;
use App\Modules\Inventory\Settings\InventorySettings;
use Illuminate\Database\Eloquent\Relations\Relation;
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
        Gate::policy(GoodsReceipt::class, GoodsReceiptPolicy::class);
        Gate::policy(StockAdjustment::class, StockAdjustmentPolicy::class);
        Gate::policy(StockTransfer::class, StockTransferPolicy::class);
        Gate::policy(StockCount::class, StockCountPolicy::class);

        // Stock movements name the document line they come from; the audit log and approvals name the document.
        Relation::morphMap([
            'stock_count' => StockCount::class,
            'stock_count_line' => StockCountLine::class,
            'goods_receipt' => GoodsReceipt::class,
            'goods_receipt_line' => GoodsReceiptLine::class,
            'stock_adjustment' => StockAdjustment::class,
            'stock_adjustment_line' => StockAdjustmentLine::class,
            'stock_transfer' => StockTransfer::class,
            'stock_transfer_line' => StockTransferLine::class,
        ]);
    }
}
