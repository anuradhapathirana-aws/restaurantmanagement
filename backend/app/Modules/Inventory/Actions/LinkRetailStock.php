<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Enums\UnitDimension;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Menu → Dishes, **Track stock** (inventory-plan §4, §6): a bought-in item is sold from
 * one retail stock item, one piece per sale. Turning it on makes the hidden one-line recipe
 * (1 pcs of the stock item); choosing another stock item makes a new recipe version; turning it
 * off (or the item stops being bought-in) switches the recipe off. Old versions stay for audit.
 * Saved with the dish, through the Dish form (Menu asks Inventory only while the module is on).
 */
final class LinkRetailStock
{
    public const NOT_RETAIL = 'Only a bought-in item can track stock.';

    public const NO_STOCK_ITEM = 'Choose the stock item it is sold from.';

    public const BAD_STOCK_ITEM = 'Choose an active bought-in stock item kept in pieces.';

    /** @throws ValidationException */
    public function handle(MenuItem $item, bool $track, ?string $stockItemId, User $by): void
    {
        $track = $track && $item->kind === MenuItemKind::Retail;
        $stockItemId = $stockItemId === '' ? null : $stockItemId;
        $stockItem = null;
        if ($track) {
            if ($stockItemId === null) {
                throw ValidationException::withMessages(['stock_item_id' => self::NO_STOCK_ITEM]);
            }
            $stockItem = StockItem::query()->with('baseUnit')->whereKey($stockItemId)
                ->where('is_active', true)->where('kind', StockItemKind::Retail)->first();
            if ($stockItem === null || $stockItem->baseUnit->dimension !== UnitDimension::Count) {
                throw ValidationException::withMessages(['stock_item_id' => self::BAD_STOCK_ITEM]);
            }
        }

        DB::transaction(function () use ($item, $stockItem, $by): void {
            MenuItem::query()->whereKey($item->getKey())->lockForUpdate()->first();
            $current = self::activeRecipe($item);
            $currentStockItemId = $current?->lines->first()?->stock_item_id;

            if ($stockItem !== null && $item->track_stock && $currentStockItemId === $stockItem->getKey()) {
                return; // nothing changed
            }
            if ($stockItem === null && ! $item->track_stock && $current === null) {
                return;
            }

            $current?->forceFill(['is_active' => false, 'updated_by' => $by->getKey()])->save();
            if ($stockItem !== null) {
                $recipe = Recipe::query()->create([
                    'recipeable_type' => $item->getMorphClass(),
                    'recipeable_id' => $item->getKey(),
                    'version' => (int) Recipe::query()->where('recipeable_type', $item->getMorphClass())->where('recipeable_id', $item->getKey())->max('version') + 1,
                    'updated_by' => $by->getKey(),
                ]);
                $recipe->lines()->create(['stock_item_id' => $stockItem->getKey(), 'quantity' => '1', 'unit_id' => $stockItem->base_unit_id]);
            }
            $item->forceFill(['track_stock' => $stockItem !== null])->save();

            activity('inventory')->performedOn($item)->causedBy($by)->event('updated')
                ->withProperties(['track_stock' => $stockItem !== null, 'stock_item' => $stockItem?->code, 'was' => $current?->lines->first()?->stockItem->code])
                ->log($stockItem !== null
                    ? "{$item->code} {$item->name} takes stock from {$stockItem->code} {$stockItem->name}"
                    : "{$item->code} {$item->name} no longer tracks stock");
        });
    }

    /** The stock item a bought-in item is sold from, for the Dish form. */
    public static function stockItemOf(MenuItem $item): ?string
    {
        return $item->track_stock ? self::activeRecipe($item)?->lines->first()?->stock_item_id : null;
    }

    private static function activeRecipe(MenuItem $item): ?Recipe
    {
        return Recipe::query()->with('lines.stockItem')
            ->where('recipeable_type', $item->getMorphClass())->where('recipeable_id', $item->getKey())
            ->where('is_active', true)->latest('version')->first();
    }
}
