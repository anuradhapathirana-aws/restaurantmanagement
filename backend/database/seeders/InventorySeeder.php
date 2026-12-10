<?php

namespace Database\Seeders;

use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Enums\StockLocationKind;
use App\Modules\Inventory\Enums\UnitDimension;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockItemLocation;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Station;
use Illuminate\Database\Seeder;

/**
 * Inventory's starting data (inventory-plan §3), on every installation like the menu, so switching
 * the module on needs no setup: the units, categories, stock locations (linked to the kitchen and
 * bar stations), departments, a sample supplier and the retail stock items behind the seeded
 * bought-in menu items (water, cola, milk), with Track stock on for those menu items. No stock:
 * the hotel enters its opening stock.
 * Runs once per row: anything already there is left alone.
 */
class InventorySeeder extends Seeder
{
    /** code, name, dimension, factor to base, is base */
    private const UNITS = [
        ['g', 'gram', UnitDimension::Mass, '1', true],
        ['kg', 'kilogram', UnitDimension::Mass, '1000', false],
        ['ml', 'millilitre', UnitDimension::Volume, '1', true],
        ['l', 'litre', UnitDimension::Volume, '1000', false],
        ['pcs', 'piece', UnitDimension::Count, '1', true],
    ];

    private const CATEGORIES = ['Vegetables', 'Meat and fish', 'Dairy', 'Dry goods', 'Beverages', 'Spirits', 'Cleaning', 'Amenities', 'Packaging'];

    private const DEPARTMENTS = [['HSK', 'Housekeeping'], ['FO', 'Front office'], ['STAFF', 'Staff meals'], ['MNT', 'Maintenance']];

    /** code, name, category, barcode, case label, case size */
    private const RETAIL_ITEMS = [
        ['BEV-WATER500', 'Bottled water 500 ml', 'Beverages', '4792024000105', 'Case 24', '24'],
        ['BEV-COLA330', 'Cola can 330 ml', 'Beverages', '4792024000211', 'Case 24', '24'],
        ['DAI-MILK180', 'Fresh milk packet 180 ml', 'Dairy', '4796004520031', 'Case 30', '30'],
    ];

    public function run(): void
    {
        foreach (self::UNITS as [$code, $name, $dimension, $factor, $isBase]) {
            Unit::query()->firstOrCreate(['code' => $code], ['name' => $name, 'dimension' => $dimension, 'factor_to_base' => $factor, 'is_base' => $isBase]);
        }
        foreach (self::CATEGORIES as $sort => $name) {
            StockCategory::query()->firstOrCreate(['name' => $name, 'parent_id' => null], ['sort' => $sort * 10]);
        }
        foreach (self::DEPARTMENTS as [$code, $name]) {
            Department::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }
        Supplier::query()->firstOrCreate(['code' => 'SAMPLE'], ['name' => 'Sample wholesale supplier', 'payment_terms_days' => 30]);

        $locations = $this->locations();
        $pcs = Unit::query()->where('code', 'pcs')->firstOrFail();

        foreach (self::RETAIL_ITEMS as [$code, $name, $category, $barcode, $case, $size]) {
            if (StockItem::withTrashed()->where('code', $code)->exists()) {
                continue;
            }
            $item = StockItem::query()->create([
                'code' => $code,
                'name' => $name,
                'stock_category_id' => StockCategory::query()->where('name', $category)->value('id'),
                'kind' => StockItemKind::Retail,
                'base_unit_id' => $pcs->getKey(),
                'barcode' => $barcode,
            ]);
            $item->packs()->create(['label' => $case, 'factor_to_base' => $size, 'is_purchase_default' => true]);
            foreach (['MAIN-STORE' => ['48', '96'], 'BAR' => ['12', '48']] as $location => [$reorderAt, $par]) {
                StockItemLocation::query()->create([
                    'stock_item_id' => $item->getKey(),
                    'stock_location_id' => $locations[$location]->getKey(),
                    'reorder_level' => $reorderAt,
                    'par_level' => $par,
                ]);
            }
            $this->trackStock($item, $barcode);
        }
    }

    /** Track stock on for the seeded bought-in menu item with the same barcode (as LinkRetailStock makes it). */
    private function trackStock(StockItem $stockItem, string $barcode): void
    {
        $menuItem = MenuItem::query()->where('barcode', $barcode)->where('kind', MenuItemKind::Retail)->first();
        if ($menuItem === null) {
            return;
        }
        $recipe = Recipe::query()->create(['recipeable_type' => $menuItem->getMorphClass(), 'recipeable_id' => $menuItem->getKey()]);
        $recipe->lines()->create(['stock_item_id' => $stockItem->getKey(), 'quantity' => '1', 'unit_id' => $stockItem->base_unit_id]);
        $menuItem->forceFill(['track_stock' => true])->save();
    }

    /**
     * MAIN-STORE and MINIBAR are central; KITCHEN and BAR belong to the main outlet, and its
     * kitchen and bar stations take stock from them. Lines with no station (counter retail)
     * take it from the bar.
     *
     * @return array<string, StockLocation>
     */
    private function locations(): array
    {
        $outlet = Terminal::query()->where('code', 'POS-01')->first()->outlet ?? Outlet::query()->where('code', 'MAIN')->firstOrFail();
        $rows = [
            'MAIN-STORE' => ['Main store', StockLocationKind::Store, null],
            'KITCHEN' => ['Kitchen', StockLocationKind::Kitchen, $outlet->getKey()],
            'BAR' => ['Bar', StockLocationKind::Bar, $outlet->getKey()],
            'MINIBAR' => ['Minibar', StockLocationKind::Minibar, null],
        ];

        $locations = [];
        foreach ($rows as $code => [$name, $kind, $outletId]) {
            $locations[$code] = StockLocation::query()->firstOrCreate(['code' => $code], ['name' => $name, 'kind' => $kind, 'outlet_id' => $outletId]);
        }

        foreach (['kitchen' => 'KITCHEN', 'bar' => 'BAR'] as $station => $location) {
            Station::query()->where('outlet_id', $outlet->getKey())->where('code', $station)->whereNull('stock_location_id')
                ->update(['stock_location_id' => $locations[$location]->getKey()]);
        }
        Outlet::query()->whereKey($outlet->getKey())->whereNull('default_stock_location_id')
            ->update(['default_stock_location_id' => $locations['BAR']->getKey()]);

        return $locations;
    }
}
