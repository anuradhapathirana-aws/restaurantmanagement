<?php

use App\Modules\Inventory\Actions\SaveStockCategory;
use App\Modules\Inventory\Actions\SaveStockItem;
use App\Modules\Inventory\Actions\SaveStockLocation;
use App\Modules\Inventory\Actions\SaveUnit;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Filament\Resources\StockItems\Pages\CreateStockItem;
use App\Modules\Inventory\Filament\Resources\StockLocations\Pages\ManageStockLocations;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Models\Station;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->admin = signInAs('admin');
    $this->unit = fn (string $code): string => Unit::query()->where('code', $code)->value('id');
    $this->category = StockCategory::query()->where('name', 'Beverages')->value('id');
    $this->item = fn (array $overrides = []): array => [
        'code' => 'BEV-LION625',
        'name' => 'Lager 625 ml',
        'stock_category_id' => $this->category,
        'kind' => 'retail',
        'base_unit_id' => ($this->unit)('pcs'),
        ...$overrides,
    ];
});

it('saves an item with its packs and location settings, and logs it', function (): void {
    $bar = StockLocation::query()->where('code', 'BAR')->value('id');

    $item = app(SaveStockItem::class)->handle(null, ($this->item)([
        'barcode' => '4791234500017',
        'packs' => [['label' => 'Case 12', 'factor_to_base' => '12', 'barcode' => '4791234500024', 'is_purchase_default' => true]],
        'locations' => [['stock_location_id' => $bar, 'reorder_level' => '24', 'par_level' => '72', 'bin' => 'B2']],
    ]), $this->admin);

    expect($item->kind)->toBe(StockItemKind::Retail)
        ->and($item->packs()->sole()->only(['label', 'factor_to_base', 'is_purchase_default']))->toBe(['label' => 'Case 12', 'factor_to_base' => '12.000', 'is_purchase_default' => true])
        ->and($item->locationSettings()->sole()->only(['reorder_level', 'par_level', 'bin', 'is_stocked']))->toBe(['reorder_level' => '24.000', 'par_level' => '72.000', 'bin' => 'B2', 'is_stocked' => true])
        ->and(Activity::query()->where('log_name', 'inventory')->latest('id')->first()->description)->toBe('Stock item BEV-LION625 Lager 625 ml added');
});

it('keeps retail items in pcs', function (): void {
    expect(fn () => app(SaveStockItem::class)->handle(null, ($this->item)(['base_unit_id' => ($this->unit)('ml')]), $this->admin))
        ->toThrow(ValidationException::class, 'Retail items are kept in pcs, because each sale takes one.');
});

it('refuses a unit that is not a base unit', function (): void {
    expect(fn () => app(SaveStockItem::class)->handle(null, ($this->item)(['kind' => 'ingredient', 'base_unit_id' => ($this->unit)('kg')]), $this->admin))
        ->toThrow(ValidationException::class, 'Choose a base unit: g, ml or pcs.');
});

it('refuses a barcode another item or its pack already has', function (): void {
    // The seeded water carries 4792024000105.
    expect(fn () => app(SaveStockItem::class)->handle(null, ($this->item)(['packs' => [['label' => 'Case 12', 'factor_to_base' => '12', 'barcode' => '4792024000105']]]), $this->admin))
        ->toThrow(ValidationException::class, 'Barcode 4792024000105 already belongs to another stock item.');
});

it('allows one usual purchase pack only', function (): void {
    $packs = [
        ['label' => 'Case 12', 'factor_to_base' => '12', 'is_purchase_default' => true],
        ['label' => 'Case 24', 'factor_to_base' => '24', 'is_purchase_default' => true],
    ];

    expect(fn () => app(SaveStockItem::class)->handle(null, ($this->item)(['packs' => $packs]), $this->admin))
        ->toThrow(ValidationException::class, 'Only one pack can be the one you usually buy in.');
});

it('keeps the base unit once the item has stock movements', function (): void {
    $item = app(SaveStockItem::class)->handle(null, ($this->item)(['kind' => 'ingredient', 'base_unit_id' => ($this->unit)('ml')]), $this->admin);
    DB::transaction(fn () => app(StockLedger::class)->post([new StockEntry($item->getKey(), StockLocation::query()->where('code', 'BAR')->value('id'), StockMovementType::Opening, '750', $item, '1.2')], $this->admin));

    expect(fn () => app(SaveStockItem::class)->handle($item, ($this->item)(['kind' => 'ingredient', 'base_unit_id' => ($this->unit)('g')]), $this->admin))
        ->toThrow(ValidationException::class, 'This item already has stock movements, so its base unit can\'t change.');
});

it('changes only the name of a base unit, and adds units that convert to one', function (): void {
    $grams = Unit::query()->where('code', 'g')->sole();
    app(SaveUnit::class)->handle($grams, ['code' => 'gr', 'name' => 'grams', 'dimension' => 'volume', 'factor_to_base' => '5'], $this->admin);
    $tot = app(SaveUnit::class)->handle(null, ['code' => 'tot', 'name' => 'tot', 'dimension' => 'volume', 'factor_to_base' => '25'], $this->admin);

    expect($grams->refresh()->only(['code', 'name', 'factor_to_base']))->toBe(['code' => 'g', 'name' => 'grams', 'factor_to_base' => '1.000000'])
        ->and($tot->is_base)->toBeFalse()
        ->and($tot->factor_to_base)->toBe('25.000000');
});

it('keeps categories one level deep', function (): void {
    $beverages = StockCategory::query()->where('name', 'Beverages')->sole();
    $spirits = app(SaveStockCategory::class)->handle(null, ['name' => 'Arrack', 'parent_id' => $beverages->getKey()], $this->admin);

    expect(fn () => app(SaveStockCategory::class)->handle(null, ['name' => 'Old arrack', 'parent_id' => $spirits->getKey()], $this->admin))
        ->toThrow(ValidationException::class, 'A category can only sit one level down. Choose a top-level category.');
});

it('writes location codes in capitals and keeps a location with stock switched on', function (): void {
    $pool = app(SaveStockLocation::class)->handle(null, ['code' => 'pool-bar', 'name' => 'Pool bar', 'kind' => 'bar'], $this->admin);
    $water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    DB::transaction(fn () => app(StockLedger::class)->post([new StockEntry($water->getKey(), $pool->getKey(), StockMovementType::Opening, '6', $water, '100')], $this->admin));

    expect($pool->code)->toBe('POOL-BAR')
        ->and(fn () => app(SaveStockLocation::class)->handle($pool, ['code' => 'POOL-BAR', 'name' => 'Pool bar', 'kind' => 'bar', 'is_active' => false], $this->admin))
        ->toThrow(ValidationException::class, 'This location still holds stock. Transfer it or count it to zero first.');
});

it('seeds the locations, links the kitchen and bar stations, and runs only once', function (): void {
    $this->seed(InventorySeeder::class);

    expect(StockLocation::query()->pluck('code')->sort()->values()->all())->toBe(['BAR', 'KITCHEN', 'MAIN-STORE', 'MINIBAR'])
        ->and(Station::query()->where('code', 'bar')->sole()->stock_location_id)->toBe(StockLocation::query()->where('code', 'BAR')->value('id'))
        ->and(StockItem::query()->where('kind', 'retail')->count())->toBe(3);
});

it('adds a stock item from Admin → Inventory → Stock items', function (): void {
    Livewire::test(CreateStockItem::class)
        ->fillForm(($this->item)(['packs' => [['label' => 'Case 12', 'factor_to_base' => '12']]]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(StockItem::query()->where('code', 'BEV-LION625')->sole()->packs()->count())->toBe(1);
});

it('shows an Action refusal under its field on the stock item page', function (): void {
    Livewire::test(CreateStockItem::class)
        ->fillForm(($this->item)(['base_unit_id' => ($this->unit)('ml')]))
        ->call('create')
        ->assertHasFormErrors(['base_unit_id']);
});

it('adds a stock location from its list', function (): void {
    Livewire::test(ManageStockLocations::class)
        ->callAction('create', data: ['code' => 'POOL-BAR', 'name' => 'Pool bar', 'kind' => 'bar', 'is_active' => true])
        ->assertHasNoFormErrors();

    expect(StockLocation::query()->where('code', 'POOL-BAR')->exists())->toBeTrue();
});
