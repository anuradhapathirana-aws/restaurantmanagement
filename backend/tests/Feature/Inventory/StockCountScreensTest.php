<?php

use App\Core\Enums\SettingScope;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Inventory\Actions\FinishStockCount;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\StartStockCount;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages\EditStockAdjustment;
use App\Modules\Inventory\Filament\Resources\StockCounts\Pages\CreateStockCount;
use App\Modules\Inventory\Filament\Resources\StockCounts\Pages\EditStockCount;
use App\Modules\Inventory\Filament\Resources\StockCounts\Pages\ViewStockCount;
use App\Modules\Inventory\Filament\Resources\StockCounts\StockCountResource;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\StockApprovals;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $manager = User::factory()->create(['pin' => '9876']);
    $manager->assignRole('manager');
    $this->by = signInAs('storekeeper');
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();
    $this->adjust = fn (string $type, string $qty, ?string $cost = null) => app(SaveStockAdjustment::class)->handle(null, [
        'type' => $type,
        'stock_location_id' => $this->store->getKey(),
        'note' => 'Test',
        'lines' => [['stock_item_id' => $this->water->getKey(), 'qty' => $qty, 'unit_cost' => $cost]],
    ], $this->by);
    app(PostStockAdjustment::class)->handle(($this->adjust)('opening', '48', '50'), $this->by);
});

it('starts a count, takes the counts on the sheet, finishes and posts it', function (): void {
    Repeater::fake();
    $this->get(StockCountResource::getUrl('index'))->assertOk();

    Livewire::test(CreateStockCount::class)
        ->fillForm(['stock_location_id' => $this->store->getKey(), 'scope' => 'selected', 'stock_item_ids' => [$this->water->getKey()], 'blind' => true])
        ->call('create')
        ->assertHasNoFormErrors();
    $count = StockCount::query()->sole();

    $this->get(StockCountResource::getUrl('edit', ['record' => $count]))->assertOk()->assertSee('Hidden');

    Livewire::test(EditStockCount::class, ['record' => $count->getKey()])
        ->fillForm(['lines' => [0 => ['counted_qty' => '45']]])
        ->callAction('finish')
        ->assertRedirect(StockCountResource::getUrl('view', ['record' => $count]));
    expect($count->refresh()->status)->toBe(CountStatus::Review);

    $this->get(StockCountResource::getUrl('view', ['record' => $count]))->assertOk()->assertSee('-3 pcs');

    Livewire::test(ViewStockCount::class, ['record' => $count->getKey()])
        ->callAction('post')
        ->assertHasNoActionErrors();

    expect($count->refresh()->status)->toBe(CountStatus::Posted)
        ->and((string) StockLevel::query()->where('stock_item_id', $this->water->getKey())->value('on_hand'))->toBe('45.000');
});

it('asks for a manager PIN in the Post pop-up when an adjustment is worth more than the limit', function (): void {
    app(UpdateSetting::class)->handle('inventory.adjustment_approval_threshold', '100.00', SettingScope::Global);
    $waste = ($this->adjust)('waste', '10'); // 500

    Livewire::test(EditStockAdjustment::class, ['record' => $waste->getKey()])
        ->mountAction('post')
        ->assertActionDataSet(['pin' => null])
        ->setActionData(['pin' => '1111', 'approval_reason' => 'Spoiled'])
        ->callMountedAction()
        ->assertHasActionErrors(['pin' => StockApprovals::WRONG_PIN]);
    expect($waste->refresh()->status)->toBe(StockDocStatus::Draft);

    Livewire::test(EditStockAdjustment::class, ['record' => $waste->getKey()])
        ->callAction('post', data: ['pin' => '9876', 'approval_reason' => 'Spoiled'])
        ->assertHasNoActionErrors();
    expect($waste->refresh()->status)->toBe(StockDocStatus::Posted)
        ->and($waste->approval_id)->not->toBeNull();
});

it('hides Post on a count from someone without inventory.count_post', function (): void {
    $count = app(StartStockCount::class)->handle(['stock_location_id' => $this->store->getKey(), 'scope' => 'full'], $this->by);
    $count->lines()->update(['counted_qty' => '48']);
    app(FinishStockCount::class)->handle($count, $this->by);
    $this->by->syncRoles([]);
    $this->by->givePermissionTo(['inventory.view', 'inventory.count']);

    Livewire::test(ViewStockCount::class, ['record' => $count->getKey()])
        ->assertActionHidden('post')
        ->assertActionVisible('reopen');
});
