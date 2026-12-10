<?php

use App\Core\Enums\SettingScope;
use App\Core\Settings\Actions\UpdateSetting;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\SaveGoodsReceipt;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\SaveStockTransfer;
use App\Modules\Inventory\Actions\SendStockTransfer;
use App\Modules\Inventory\Enums\AdjustmentType;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages\CreateGoodsReceipt;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages\EditGoodsReceipt;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages\EditStockAdjustment;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Modules\Inventory\Filament\Resources\StockTransfers\Pages\EditStockTransfer;
use App\Modules\Inventory\Filament\Resources\StockTransfers\Pages\ViewStockTransfer;
use App\Modules\Inventory\Filament\Resources\StockTransfers\StockTransferResource;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\Supplier;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->by = signInAs('storekeeper');
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();
    $this->bar = StockLocation::query()->where('code', 'BAR')->sole();
    $this->supplier = Supplier::query()->where('code', 'SAMPLE')->sole();
    $this->onHand = fn (StockLocation $at): ?string => StockLevel::query()
        ->where('stock_item_id', $this->water->getKey())->where('stock_location_id', $at->getKey())->value('on_hand');
});

it('opens every stock document list and form for the storekeeper', function (string $url): void {
    $this->get($url)->assertOk();
})->with([
    'goods received' => fn (): string => GoodsReceiptResource::getUrl('index'),
    'new goods receipt' => fn (): string => GoodsReceiptResource::getUrl('create'),
    'adjustments' => fn (): string => StockAdjustmentResource::getUrl('index'),
    'opening stock' => fn (): string => StockAdjustmentResource::getUrl('create', ['type' => 'opening']),
    'transfers' => fn (): string => StockTransferResource::getUrl('index'),
    'new transfer' => fn (): string => StockTransferResource::getUrl('create'),
]);

it('refuses the stock documents to a cashier', function (): void {
    signInAs('cashier');

    $this->get(GoodsReceiptResource::getUrl('index'))->assertForbidden();
});

it('receives goods: saves a draft from the form, then posts it from its page', function (): void {
    Repeater::fake();

    Livewire::test(CreateGoodsReceipt::class)
        ->fillForm([
            'supplier_id' => $this->supplier->getKey(),
            'stock_location_id' => $this->store->getKey(),
            'supplier_invoice_no' => 'INV-9',
            'lines' => [['stock_item_id' => $this->water->getKey(), 'stock_item_unit_id' => null, 'qty' => '12', 'unit_price' => '55']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $grn = GoodsReceipt::query()->sole();
    expect($grn->status)->toBe(StockDocStatus::Draft)
        ->and(($this->onHand)($this->store))->toBeNull();

    Livewire::test(EditGoodsReceipt::class, ['record' => $grn->getKey()])
        ->callAction('post')
        ->assertRedirect(GoodsReceiptResource::getUrl('view', ['record' => $grn]));

    expect($grn->refresh()->status)->toBe(StockDocStatus::Posted)
        ->and(($this->onHand)($this->store))->toBe('12.000');
});

it('opens a posted goods receipt read-only: its edit page is refused', function (): void {
    $grn = app(SaveGoodsReceipt::class)->handle(null, [
        'supplier_id' => $this->supplier->getKey(),
        'stock_location_id' => $this->store->getKey(),
        'lines' => [['stock_item_id' => $this->water->getKey(), 'qty' => '1', 'unit_price' => '55']],
    ], $this->by);
    $grn->forceFill(['status' => StockDocStatus::Posted])->save();

    $this->get(GoodsReceiptResource::getUrl('edit', ['record' => $grn]))->assertForbidden();
    $this->get(GoodsReceiptResource::getUrl('view', ['record' => $grn]))->assertOk()->assertSee('Posted');
});

it('starts the form as opening stock from the "Enter opening stock" button', function (): void {
    Livewire::withQueryParams(['type' => 'opening'])
        ->test(CreateStockAdjustment::class)
        ->assertSchemaStateSet(['type' => AdjustmentType::Opening]);
});

it('shows an Action refusal under the items when an adjustment is posted', function (): void {
    $adjustment = app(SaveStockAdjustment::class)->handle(null, [
        'type' => 'waste',
        'stock_location_id' => $this->store->getKey(),
        'note' => 'Dropped',
        'lines' => [['stock_item_id' => $this->water->getKey(), 'qty' => '2']],
    ], $this->by);
    app(UpdateSetting::class)->handle('inventory.allow_negative_stock', false, SettingScope::Global);

    Livewire::test(EditStockAdjustment::class, ['record' => $adjustment->getKey()])
        ->callAction('post')
        ->assertNotified('Not enough Bottled water 500 ml at Main store: 0 pcs in stock.');

    expect($adjustment->refresh()->status)->toBe(StockDocStatus::Draft);
});

it('sends a transfer with the quantities confirmed in the pop-up, and receives it on its page', function (): void {
    Repeater::fake();
    app(PostStockAdjustment::class)->handle(app(SaveStockAdjustment::class)->handle(null, [
        'type' => 'opening',
        'stock_location_id' => $this->store->getKey(),
        'lines' => [['stock_item_id' => $this->water->getKey(), 'qty' => '50', 'unit_cost' => '50']],
    ], $this->by), $this->by);
    $transfer = app(SaveStockTransfer::class)->handle(null, [
        'from_location_id' => $this->store->getKey(),
        'to_location_id' => $this->bar->getKey(),
        'lines' => [['stock_item_id' => $this->water->getKey(), 'qty_requested' => '20']],
    ], $this->by);

    Livewire::test(EditStockTransfer::class, ['record' => $transfer->getKey()])
        ->callAction('send', data: ['lines' => [0 => ['qty' => '15']]])
        ->assertHasNoActionErrors();

    expect($transfer->refresh()->status)->toBe(TransferStatus::Sent)
        ->and(($this->onHand)($this->store))->toBe('35.000');

    Livewire::test(ViewStockTransfer::class, ['record' => $transfer->getKey()])
        ->callAction('receive', data: ['lines' => [0 => ['qty' => '15']]])
        ->assertHasNoActionErrors();

    expect($transfer->refresh()->status)->toBe(TransferStatus::Received)
        ->and(($this->onHand)($this->bar))->toBe('15.000');
});

it('lets only someone with inventory.transfer_receive receive a transfer', function (): void {
    $transfer = app(SaveStockTransfer::class)->handle(null, [
        'from_location_id' => $this->store->getKey(),
        'to_location_id' => $this->bar->getKey(),
        'lines' => [['stock_item_id' => $this->water->getKey(), 'qty_requested' => '1']],
    ], $this->by);
    app(SendStockTransfer::class)->handle($transfer, [], $this->by);
    $this->by->syncRoles([]);
    $this->by->givePermissionTo('inventory.view');

    Livewire::test(ViewStockTransfer::class, ['record' => $transfer->getKey()])
        ->assertActionHidden('receive');
});

it('never lets a stock document be deleted', function (): void {
    expect($this->by->can('delete', new StockAdjustment))->toBeFalse()
        ->and($this->by->can('delete', new GoodsReceipt))->toBeFalse();
});
