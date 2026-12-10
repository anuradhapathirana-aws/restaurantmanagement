<?php

use App\Core\Filament\Resources\Outlets\Pages\EditOutlet;
use App\Core\Models\Outlet;
use App\Modules\Inventory\Actions\LinkRetailStock;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\EditDish;
use App\Modules\Menu\Filament\Resources\Stations\Pages\ManageStations;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Station;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/* F14 hooks on the Menu and Outlet screens, with Inventory on (phpunit.xml). */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    signInAs('admin');
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->cola = StockItem::query()->where('code', 'BEV-COLA330')->sole();
    $this->waterItem = MenuItem::query()->where('barcode', $this->water->barcode)->sole();
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();
});

it('shows a bought-in item\'s stock item on the Dish form and saves another with the dish', function (): void {
    Livewire::test(EditDish::class, ['record' => $this->waterItem->getKey()])
        ->assertSchemaStateSet(['track_stock' => true, 'stock_item_id' => $this->water->id])
        ->fillForm(['stock_item_id' => $this->cola->id, 'name' => 'Still water'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(LinkRetailStock::stockItemOf($this->waterItem->refresh()))->toBe($this->cola->id)
        ->and($this->waterItem->name)->toBe('Still water');
});

it('asks for the stock item when Track stock is on, and saves nothing without it', function (): void {
    Livewire::test(EditDish::class, ['record' => $this->waterItem->getKey()])
        ->fillForm(['stock_item_id' => null, 'name' => 'Still water'])
        ->call('save')
        ->assertHasFormErrors(['stock_item_id' => 'required']);

    expect($this->waterItem->refresh()->name)->toBe('Bottled water (500 ml)');
});

it('hides Track stock for a dish', function (): void {
    Livewire::test(EditDish::class, ['record' => MenuItem::query()->where('code', '104')->value('id')])
        ->assertFormFieldHidden('track_stock');
});

it('saves a station\'s stock location', function (): void {
    $bar = Station::query()->where('code', 'bar')->sole();

    Livewire::test(ManageStations::class)
        ->callAction(TestAction::make('edit')->table($bar), data: ['stock_location_id' => $this->store->id])
        ->assertHasNoFormErrors();

    expect($bar->refresh()->stock_location_id)->toBe($this->store->id);
});

it('saves an outlet\'s default stock location', function (): void {
    $outlet = Outlet::query()->where('code', 'MAIN')->sole();

    Livewire::test(EditOutlet::class, ['record' => $outlet->getKey()])
        ->fillForm(['default_stock_location_id' => $this->store->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($outlet->refresh()->default_stock_location_id)->toBe($this->store->id);
});
