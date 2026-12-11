<?php

namespace Database\Seeders;

use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Modules\Billing\Models\Reason;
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
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\Station;
use Illuminate\Database\Seeder;

/**
 * Inventory's starting data (inventory-plan §3), on every installation like the menu, so switching
 * the module on needs no setup: the units, categories, stock locations (linked to the kitchen and
 * bar stations), departments, a sample supplier and the retail stock items behind the seeded
 * bought-in menu items (water, cola, milk), with Track stock on for those menu items, and (F15) a
 * few ingredients with sample recipes: Chicken Kottu, its protein options, the Boiled egg extra and
 * the curry sauce it is made with. No stock: the hotel enters its opening stock.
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

    /** code, name, category, base unit, kind */
    private const INGREDIENTS = [
        ['ING-ROTI', 'Godamba roti', 'Dry goods', 'g', StockItemKind::Ingredient],
        ['ING-CHICKEN', 'Chicken, boneless', 'Meat and fish', 'g', StockItemKind::Ingredient],
        ['ING-EGG', 'Eggs', 'Dairy', 'pcs', StockItemKind::Ingredient],
        ['ING-CHEESE', 'Cheese', 'Dairy', 'g', StockItemKind::Ingredient],
        ['ING-ONION', 'Red onion', 'Vegetables', 'g', StockItemKind::Ingredient],
        ['ING-LEEKS', 'Leeks', 'Vegetables', 'g', StockItemKind::Ingredient],
        ['ING-CARROT', 'Carrot', 'Vegetables', 'g', StockItemKind::Ingredient],
        ['ING-OIL', 'Coconut oil', 'Dry goods', 'ml', StockItemKind::Ingredient],
        ['ING-COCOMILK', 'Coconut milk', 'Dry goods', 'ml', StockItemKind::Ingredient],
        ['ING-CURRYPWD', 'Curry powder', 'Dry goods', 'g', StockItemKind::Ingredient],
        ['PRP-CURRY', 'Curry sauce', 'Dry goods', 'ml', StockItemKind::Prep],
    ];

    /**
     * Sample recipes: the owner, then [stock item code, quantity, unit, waste %]. The dish leaves
     * out the protein; each Protein option carries its own (inventory-plan §4).
     */
    private const RECIPES = [
        ['prep', 'PRP-CURRY', [['ING-ONION', '500', 'g', '10'], ['ING-COCOMILK', '1', 'l', '0'], ['ING-CURRYPWD', '80', 'g', '0'], ['ING-OIL', '100', 'ml', '0']], ['2', 'l']],
        ['dish', 'Chicken Kottu', [['ING-ROTI', '200', 'g', '0'], ['ING-ONION', '30', 'g', '10'], ['ING-LEEKS', '30', 'g', '15'], ['ING-CARROT', '30', 'g', '10'], ['ING-OIL', '15', 'ml', '0'], ['PRP-CURRY', '100', 'ml', '0']], null],
        ['option', 'Chicken Kottu|Protein|Chicken', [['ING-CHICKEN', '120', 'g', '0']], null],
        ['option', 'Chicken Kottu|Protein|Egg', [['ING-EGG', '2', 'pcs', '0']], null],
        ['option', 'Chicken Kottu|Protein|Cheese & chicken', [['ING-CHICKEN', '120', 'g', '0'], ['ING-CHEESE', '40', 'g', '0']], null],
        ['option', 'Chicken Kottu|Protein|Vegetable', [['ING-CARROT', '50', 'g', '10'], ['ING-LEEKS', '50', 'g', '15']], null],
        ['option', 'Rice & Curry, Chicken|Extras|Boiled egg', [['ING-EGG', '1', 'pcs', '0']], null],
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

        $this->sampleRecipes($locations);
        $this->voidStockActions();
    }

    /**
     * What the seeded void reasons do to the stock of a sent dish (inventory-plan §6, agreed
     * 6 Dec 2026 for the line reasons; F15 D7 for the order reasons). Only reasons still without
     * one: the hotel may have changed them.
     */
    private function voidStockActions(): void
    {
        $actions = [
            'void_line' => ['Customer changed mind' => 'waste', 'Wrong item entered' => 'return', 'Out of stock' => 'return'],
            'void_order' => ['Customer left' => 'waste', 'Entered by mistake' => 'return', 'Kitchen could not make it' => 'return'],
        ];
        foreach ($actions as $context => $labels) {
            foreach ($labels as $label => $action) {
                Reason::query()->where('context', $context)->where('label', $label)->whereNull('stock_action')->update(['stock_action' => $action]);
            }
        }
    }

    /** @param  array<string, StockLocation>  $locations */
    private function sampleRecipes(array $locations): void
    {
        if (StockItem::withTrashed()->where('code', 'ING-ROTI')->exists()) {
            return;
        }
        $units = Unit::query()->pluck('id', 'code');
        $items = [];
        foreach (self::INGREDIENTS as [$code, $name, $category, $unit, $kind]) {
            $items[$code] = StockItem::query()->create([
                'code' => $code,
                'name' => $name,
                'stock_category_id' => StockCategory::query()->where('name', $category)->value('id'),
                'kind' => $kind,
                'base_unit_id' => $units[$unit],
            ]);
            StockItemLocation::query()->create(['stock_item_id' => $items[$code]->getKey(), 'stock_location_id' => $locations['KITCHEN']->getKey()]);
        }

        foreach (self::RECIPES as [$kind, $owner, $lines, $yield]) {
            $owner = match ($kind) {
                'prep' => $items[$owner],
                'dish' => MenuItem::query()->where('name', $owner)->first(),
                default => $this->option(...explode('|', $owner)),
            };
            if ($owner === null) {
                continue;
            }
            $recipe = Recipe::query()->create([
                'recipeable_type' => $owner->getMorphClass(),
                'recipeable_id' => $owner->getKey(),
                'yield_qty' => $yield[0] ?? '1',
                'yield_unit_id' => $yield === null ? null : $units[$yield[1]],
            ]);
            foreach ($lines as $sort => [$code, $quantity, $unit, $waste]) {
                $recipe->lines()->create(['stock_item_id' => $items[$code]->getKey(), 'quantity' => $quantity, 'unit_id' => $units[$unit], 'waste_percent' => $waste, 'sort' => $sort]);
            }
            if ($owner instanceof MenuItem) {
                $owner->forceFill(['track_stock' => true])->save();
            }
        }
    }

    /** The option of that name in the dish's group of that name. */
    private function option(string $dish, string $group, string $option): ?Modifier
    {
        $groupId = MenuItem::query()->where('name', $dish)->first()?->modifierGroups()->where('name', $group)->value('modifier_groups.id');

        return $groupId === null ? null : Modifier::query()->where('modifier_group_id', $groupId)->where('name', $option)->first();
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
