<?php

use App\Core\Enums\SettingScope;
use App\Core\Settings\Actions\UpdateSetting;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\SaveRecipe;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\StopRecipe;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\RecipeCosting;
use App\Modules\Menu\Models\MenuItem;
use Brick\Math\BigDecimal;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
 * F15 recipes (inventory-plan §4) and their cost (§7). The seeded Chicken Kottu recipe: 200 g
 * roti, 30 g onion (+10% waste), 30 g leeks (+15%), 30 g carrot (+10%), 15 ml oil and 100 ml curry
 * sauce, a prep item made 2 l at a time from 500 g onion (+10%), 1 l coconut milk, 80 g curry
 * powder and 100 ml oil.
 */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->manager = signInAs('manager');
    $this->kottu = MenuItem::query()->where('name', 'Chicken Kottu')->sole();
    $this->units = Unit::query()->pluck('id', 'code');
    $this->item = fn (string $code): StockItem => StockItem::query()->where('code', $code)->sole();
});

/** Opening stock at the kitchen, so the items have an average cost: [code => [qty, cost per base unit]]. */
function rcOpening(array $items): void
{
    $kitchen = StockLocation::query()->where('code', 'KITCHEN')->sole();
    $lines = [];
    foreach ($items as $code => [$qty, $cost]) {
        $lines[] = ['stock_item_id' => StockItem::query()->where('code', $code)->value('id'), 'qty' => $qty, 'unit_cost' => $cost];
    }
    app(PostStockAdjustment::class)->handle(app(SaveStockAdjustment::class)->handle(null, [
        'type' => 'opening', 'stock_location_id' => $kitchen->getKey(), 'lines' => $lines,
    ], test()->manager), test()->manager);
}

/** One line of a recipe: [stock item code, quantity, unit code, waste %]. */
function rcLines(array ...$lines): array
{
    return ['lines' => array_map(fn (array $l): array => [
        'stock_item_id' => StockItem::query()->where('code', $l[0])->value('id'),
        'quantity' => $l[1],
        'unit_id' => Unit::query()->where('code', $l[2])->value('id'),
        'waste_percent' => $l[3] ?? '0',
    ], $lines)];
}

function rcPrep(string $code): StockItem
{
    return StockItem::query()->create([
        'code' => $code, 'name' => $code, 'kind' => StockItemKind::Prep,
        'stock_category_id' => StockCategory::query()->value('id'),
        'base_unit_id' => Unit::query()->where('code', 'g')->value('id'),
    ]);
}

it('saves a new version, keeps the old one switched off and logs who changed it', function (): void {
    $first = Recipe::query()->where('recipeable_id', $this->kottu->id)->sole();

    $second = app(SaveRecipe::class)->handle($this->kottu, rcLines(['ING-ROTI', '220', 'g'], ['ING-OIL', '20', 'ml']), $this->manager);

    expect($second->version)->toBe(2)
        ->and($second->is_active)->toBeTrue()
        ->and($second->lines)->toHaveCount(2)
        ->and($second->lines[0]->quantity)->toBe('220.000')
        ->and($first->refresh()->is_active)->toBeFalse()
        ->and($first->lines)->toHaveCount(6)
        ->and($this->kottu->refresh()->track_stock)->toBeTrue();

    $log = Activity::query()->where('log_name', 'inventory')->where('subject_id', $second->id)->sole();
    expect($log->causer_id)->toBe($this->manager->id)
        ->and($log->description)->toBe("Recipe of {$this->kottu->code} Chicken Kottu saved as version 2");
});

it('makes no new version when nothing changed', function (): void {
    $lines = rcLines(['ING-ROTI', '220', 'g'], ['ING-OIL', '20', 'ml', '5']);
    $saved = app(SaveRecipe::class)->handle($this->kottu, $lines, $this->manager);

    expect(app(SaveRecipe::class)->handle($this->kottu, $lines, $this->manager)->id)->toBe($saved->id)
        ->and(Recipe::query()->where('recipeable_id', $this->kottu->id)->count())->toBe(2);
});

it('switches a dish to take stock with its first recipe, and off again with Stop taking stock', function (): void {
    $hoppers = MenuItem::query()->where('name', 'Egg Hoppers (2)')->sole();
    expect($hoppers->track_stock)->toBeFalse();

    app(SaveRecipe::class)->handle($hoppers, rcLines(['ING-EGG', '2', 'pcs']), $this->manager);
    expect($hoppers->refresh()->track_stock)->toBeTrue();

    app(StopRecipe::class)->handle($hoppers, $this->manager);
    expect($hoppers->refresh()->track_stock)->toBeFalse()
        ->and(SaveRecipe::activeRecipe($hoppers))->toBeNull()
        ->and(Recipe::query()->where('recipeable_id', $hoppers->id)->sole()->is_active)->toBeFalse();
});

it('refuses a unit that doesn\'t measure the item', function (): void {
    app(SaveRecipe::class)->handle($this->kottu, rcLines(['ING-ROTI', '200', 'ml']), $this->manager);
})->throws(ValidationException::class, 'Line 1: choose a unit Godamba roti is measured in.');

it('refuses waste of 100% or more', function (): void {
    app(SaveRecipe::class)->handle($this->kottu, rcLines(['ING-ROTI', '200', 'g', '100']), $this->manager);
})->throws(ValidationException::class, 'Line 1: the waste must be from 0 to 99.99%.');

it('refuses a recipe for a bought-in item, a buffet cover or a stock item not made in house', function (): void {
    $water = MenuItem::query()->where('name', 'Bottled water (500 ml)')->sole();
    $buffet = MenuItem::query()->where('name', 'Lunch buffet, adult')->sole();

    expect(fn () => app(SaveRecipe::class)->handle($water, rcLines(['ING-EGG', '1', 'pcs']), $this->manager))
        ->toThrow(ValidationException::class, SaveRecipe::NO_RECIPE_FOR_KIND)
        ->and(fn () => app(SaveRecipe::class)->handle($buffet, rcLines(['ING-EGG', '1', 'pcs']), $this->manager))
        ->toThrow(ValidationException::class, SaveRecipe::NO_RECIPE_FOR_KIND)
        ->and(fn () => app(SaveRecipe::class)->handle(($this->item)('ING-ROTI'), rcLines(['ING-EGG', '1', 'pcs']), $this->manager))
        ->toThrow(ValidationException::class, SaveRecipe::NOT_PREP);
});

it('refuses a prep item made from itself, directly or through another prep item', function (): void {
    $dough = rcPrep('PRP-DOUGH');
    $filling = rcPrep('PRP-FILLING');
    $yield = ['yield_qty' => '1', 'yield_unit_id' => $this->units['kg']];
    app(SaveRecipe::class)->handle($dough, $yield + rcLines(['PRP-FILLING', '100', 'g']), $this->manager);

    expect(fn () => app(SaveRecipe::class)->handle($filling, $yield + rcLines(['ING-ROTI', '100', 'g'], ['PRP-DOUGH', '100', 'g']), $this->manager))
        ->toThrow(ValidationException::class, 'Line 2: PRP-DOUGH is made from PRP-FILLING, so it can\'t go into it.')
        ->and(fn () => app(SaveRecipe::class)->handle($dough, $yield + rcLines(['PRP-DOUGH', '100', 'g']), $this->manager))
        ->toThrow(ValidationException::class, 'Line 1: PRP-DOUGH can\'t go into its own recipe.');
});

it('asks how much a prep batch makes, in a unit of the prep item', function (): void {
    $curry = ($this->item)('PRP-CURRY');

    expect(fn () => app(SaveRecipe::class)->handle($curry, rcLines(['ING-ONION', '500', 'g']), $this->manager))
        ->toThrow(ValidationException::class, 'Enter how much one batch makes.')
        ->and(fn () => app(SaveRecipe::class)->handle($curry, ['yield_qty' => '2', 'yield_unit_id' => $this->units['kg']] + rcLines(['ING-ONION', '500', 'g']), $this->manager))
        ->toThrow(ValidationException::class, 'Choose a unit Curry sauce is measured in.');
});

it('costs a portion with waste and a prep item never produced, and works out the food cost', function (): void {
    rcOpening([
        'ING-ROTI' => ['1000', '0.10'], 'ING-ONION' => ['1000', '0.20'], 'ING-LEEKS' => ['1000', '0.30'],
        'ING-CARROT' => ['1000', '0.25'], 'ING-OIL' => ['1000', '0.50'], 'ING-COCOMILK' => ['1000', '0.40'], 'ING-CURRYPWD' => ['500', '2.00'],
    ]);
    $costing = app(RecipeCosting::class);
    $recipe = SaveRecipe::activeRecipe($this->kottu);

    // Curry sauce: (550 × 0.20 + 1000 × 0.40 + 80 × 2 + 100 × 0.50) ÷ 2000 ml = 0.36 a ml.
    expect((string) $costing->unitCost(($this->item)('PRP-CURRY')))->toBe('0.3600');

    // 20.00 roti + 6.60 onion + 10.35 leeks + 8.25 carrot + 7.50 oil + 36.00 curry sauce.
    $cost = $costing->perPortion($recipe);
    expect((string) $cost)->toBe('88.7000')
        ->and((string) $costing->foodCostPercent($cost, $costing->netPrice($this->kottu)))->toBe('5.4');

    // With prices that include VAT 18%, the food cost is on 1,650 ÷ 1.18 = 1,398.31.
    app(UpdateSetting::class)->handle('tax.prices_include_tax', true, SettingScope::Global);
    $costing = app(RecipeCosting::class);
    expect((string) $costing->netPrice($this->kottu))->toBe('1398.31')
        ->and((string) $costing->foodCostPercent($cost, $costing->netPrice($this->kottu)))->toBe('6.3');
});

it('flags food cost above the target', function (): void {
    $costing = app(RecipeCosting::class);

    expect($costing->target()->isEqualTo('35'))->toBeTrue()
        ->and($costing->aboveTarget($costing->foodCostPercent(BigDecimal::of('600'), BigDecimal::of('1650'))))->toBeTrue()
        ->and($costing->aboveTarget($costing->foodCostPercent(BigDecimal::of('500'), BigDecimal::of('1650'))))->toBeFalse()
        ->and($costing->aboveTarget(null))->toBeFalse();
});
