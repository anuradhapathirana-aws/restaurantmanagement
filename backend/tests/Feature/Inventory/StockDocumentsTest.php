<?php

use App\Core\Enums\SettingScope;
use App\Core\Settings\Actions\UpdateSetting;
use App\Modules\Inventory\Actions\CancelGoodsReceipt;
use App\Modules\Inventory\Actions\CancelStockTransfer;
use App\Modules\Inventory\Actions\PostGoodsReceipt;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\ReceiveStockTransfer;
use App\Modules\Inventory\Actions\SaveGoodsReceipt;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\SaveStockTransfer;
use App\Modules\Inventory\Actions\SendStockTransfer;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Enums\StockMovementType as Type;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Menu\Models\TaxRate;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->by = signInAs('storekeeper');
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->case = $this->water->packs()->sole(); // Case 24
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();
    $this->bar = StockLocation::query()->where('code', 'BAR')->sole();
    $this->supplier = Supplier::query()->where('code', 'SAMPLE')->sole();
    $this->vat = TaxRate::query()->where('name', 'VAT 18%')->sole();

    $this->receive = fn (array $lines, ?GoodsReceipt $draft = null): GoodsReceipt => app(SaveGoodsReceipt::class)->handle($draft, [
        'supplier_id' => $this->supplier->getKey(),
        'stock_location_id' => $this->store->getKey(),
        'supplier_invoice_no' => 'INV-77',
        'lines' => $lines,
    ], $this->by);
    $this->adjust = fn (string $type, array $lines, array $extra = []) => app(SaveStockAdjustment::class)->handle(null, [
        'type' => $type,
        'stock_location_id' => $this->store->getKey(),
        'note' => 'Test',
        'lines' => $lines,
        ...$extra,
    ], $this->by);
    $this->openWith = function (string $qty, string $costPerPiece): void {
        $opening = ($this->adjust)('opening', [['stock_item_id' => $this->water->getKey(), 'qty' => $qty, 'unit_cost' => $costPerPiece]]);
        app(PostStockAdjustment::class)->handle($opening, $this->by);
    };
});

function levelOf(StockItem $item, StockLocation $at): string
{
    return (string) (StockLevel::query()->where('stock_item_id', $item->getKey())->where('stock_location_id', $at->getKey())->value('on_hand') ?? '0.000');
}

describe('goods received', function (): void {
    it('saves a draft with its number and totals, and moves nothing until it is posted', function (): void {
        $grn = ($this->receive)([
            ['stock_item_id' => $this->water->getKey(), 'stock_item_unit_id' => $this->case->getKey(), 'qty' => '2', 'unit_price' => '1440', 'tax_rate_id' => $this->vat->getKey()],
        ]);

        $line = $grn->lines()->sole();
        expect($grn->number)->toBe('GRN-000001')
            ->and($grn->status)->toBe(StockDocStatus::Draft)
            ->and($line->base_qty)->toBe('48.000')
            ->and($line->line_total)->toBe('2880.00')
            ->and($line->tax_amount)->toBe('518.40')
            ->and($grn->subtotal)->toBe('2880.00')
            ->and($grn->tax_amount)->toBe('518.40')
            ->and($grn->total)->toBe('3398.40')
            ->and(StockMovement::query()->count())->toBe(0);
    });

    it('posts purchase movements in base units, costed before tax, and updates the average and last cost', function (): void {
        $grn = ($this->receive)([
            ['stock_item_id' => $this->water->getKey(), 'stock_item_unit_id' => $this->case->getKey(), 'qty' => '2', 'unit_price' => '1440', 'tax_rate_id' => $this->vat->getKey()],
        ]);

        app(PostGoodsReceipt::class)->handle($grn, $this->by);

        $movement = StockMovement::query()->sole();
        expect($movement->type)->toBe(Type::Purchase)
            ->and($movement->quantity)->toBe('48.000')
            ->and($movement->unit_cost)->toBe('60.0000')
            ->and($movement->source_type)->toBe('goods_receipt_line')
            ->and(levelOf($this->water, $this->store))->toBe('48.000')
            ->and($this->water->refresh()->avg_cost)->toBe('60.0000')
            ->and($this->water->last_cost)->toBe('60.0000')
            ->and($grn->refresh()->status)->toBe(StockDocStatus::Posted)
            ->and($grn->posted_by)->toBe($this->by->getKey())
            ->and(Activity::query()->where('log_name', 'inventory')->where('event', 'posted')->where('subject_id', $grn->getKey())->exists())->toBeTrue();
    });

    it('puts the purchase tax into the cost when inventory.purchase_tax_in_cost is on', function (): void {
        app(UpdateSetting::class)->handle('inventory.purchase_tax_in_cost', true, SettingScope::Global);
        $grn = ($this->receive)([
            ['stock_item_id' => $this->water->getKey(), 'stock_item_unit_id' => $this->case->getKey(), 'qty' => '2', 'unit_price' => '1440', 'tax_rate_id' => $this->vat->getKey()],
        ]);

        app(PostGoodsReceipt::class)->handle($grn, $this->by);

        // (2880 + 518.40) / 48 = 70.80
        expect($this->water->refresh()->avg_cost)->toBe('70.8000');
    });

    it('never changes, posts or cancels a posted GRN again', function (): void {
        $grn = ($this->receive)([['stock_item_id' => $this->water->getKey(), 'qty' => '5', 'unit_price' => '60']]);
        app(PostGoodsReceipt::class)->handle($grn, $this->by);

        expect(fn () => app(PostGoodsReceipt::class)->handle($grn, $this->by))
            ->toThrow(ValidationException::class, 'GRN-000001 is Posted, so it can\'t be posted.')
            ->and(fn () => ($this->receive)([['stock_item_id' => $this->water->getKey(), 'qty' => '9', 'unit_price' => '60']], $grn))
            ->toThrow(ValidationException::class, 'GRN-000001 is Posted, so it can\'t be changed.')
            ->and(fn () => app(CancelGoodsReceipt::class)->handle($grn, $this->by))
            ->toThrow(ValidationException::class, 'GRN-000001 is Posted, so it can\'t be cancelled.')
            ->and(levelOf($this->water, $this->store))->toBe('5.000');
    });

    it('cancels a draft, which keeps its number and can no longer be posted', function (): void {
        $grn = ($this->receive)([['stock_item_id' => $this->water->getKey(), 'qty' => '5', 'unit_price' => '60']]);

        app(CancelGoodsReceipt::class)->handle($grn, $this->by);

        expect($grn->refresh()->status)->toBe(StockDocStatus::Cancelled)
            ->and(fn () => app(PostGoodsReceipt::class)->handle($grn, $this->by))->toThrow(ValidationException::class, 'is Cancelled');
    });

    it('refuses lines without items, with a pack of another item, or with a bad quantity or price', function (array $line, string $message): void {
        $line = [...['stock_item_id' => $this->water->getKey(), 'qty' => '1', 'unit_price' => '60'], ...$line];
        if (($line['stock_item_unit_id'] ?? null) === 'cola-pack') {
            $line['stock_item_unit_id'] = StockItem::query()->where('code', 'BEV-COLA330')->sole()->packs()->value('id');
        }

        expect(fn () => ($this->receive)([$line]))->toThrow(ValidationException::class, $message);
    })->with([
        'no item' => [['stock_item_id' => ''], 'Line 1: choose an active stock item.'],
        'another item\'s pack' => [['stock_item_unit_id' => 'cola-pack'], 'Line 1: that pack doesn\'t belong to Bottled water 500 ml.'],
        'zero quantity' => [['qty' => '0'], 'Line 1: enter a quantity above zero.'],
        'negative price' => [['unit_price' => '-1'], 'Line 1: the price can\'t be below zero.'],
    ]);

    it('needs at least one line', function (): void {
        expect(fn () => ($this->receive)([]))->toThrow(ValidationException::class, 'Add at least one item.');
    });
});

describe('adjustments', function (): void {
    it('adds opening stock at the entered cost per pack', function (): void {
        $opening = ($this->adjust)('opening', [
            ['stock_item_id' => $this->water->getKey(), 'stock_item_unit_id' => $this->case->getKey(), 'qty' => '3', 'unit_cost' => '1200'],
        ], ['note' => null]);

        app(PostStockAdjustment::class)->handle($opening, $this->by);

        $movement = StockMovement::query()->sole();
        expect($opening->number)->toBe('ADJ-000001')
            ->and($movement->type)->toBe(Type::Opening)
            ->and($movement->quantity)->toBe('72.000')
            ->and($movement->unit_cost)->toBe('50.0000')
            ->and($this->water->refresh()->avg_cost)->toBe('50.0000');
    });

    it('needs a cost for every opening stock line', function (): void {
        expect(fn () => ($this->adjust)('opening', [['stock_item_id' => $this->water->getKey(), 'qty' => '3']]))
            ->toThrow(ValidationException::class, 'Line 1: enter what one costs.');
    });

    it('takes waste out at the average cost and writes that cost on the line', function (): void {
        ($this->openWith)('48', '50');
        $waste = ($this->adjust)('waste', [['stock_item_id' => $this->water->getKey(), 'stock_item_unit_id' => $this->case->getKey(), 'qty' => '1', 'unit_cost' => '999']]);

        expect($waste->lines()->sole()->qty)->toBe('-1.000')
            ->and($waste->lines()->sole()->unit_cost)->toBeNull();

        app(PostStockAdjustment::class)->handle($waste, $this->by);

        $movement = StockMovement::query()->where('type', Type::Waste->value)->sole();
        expect($movement->quantity)->toBe('-24.000')
            ->and($movement->unit_cost)->toBe('50.0000')
            ->and($waste->lines()->sole()->unit_cost)->toBe('1200.0000')
            ->and(levelOf($this->water, $this->store))->toBe('24.000')
            ->and($this->water->refresh()->avg_cost)->toBe('50.0000');
    });

    it('needs a reason for everything but opening stock', function (): void {
        expect(fn () => ($this->adjust)('damage', [['stock_item_id' => $this->water->getKey(), 'qty' => '1']], ['note' => '  ']))
            ->toThrow(ValidationException::class, 'Say why the stock is being adjusted.');
    });

    it('issues stock to a department, which every movement carries', function (): void {
        ($this->openWith)('10', '50');
        $housekeeping = Department::query()->where('code', 'HSK')->sole();

        expect(fn () => ($this->adjust)('department_issue', [['stock_item_id' => $this->water->getKey(), 'qty' => '4']]))
            ->toThrow(ValidationException::class, 'Choose the department the stock is issued to.');

        $issue = ($this->adjust)('department_issue', [['stock_item_id' => $this->water->getKey(), 'qty' => '4']], ['department_id' => $housekeeping->getKey()]);
        app(PostStockAdjustment::class)->handle($issue, $this->by);

        $movement = StockMovement::query()->where('type', Type::DepartmentIssue->value)->sole();
        expect($movement->department_id)->toBe($housekeeping->getKey())
            ->and($movement->quantity)->toBe('-4.000');
    });

    it('drops the department from any other type', function (): void {
        $housekeeping = Department::query()->where('code', 'HSK')->sole();

        $waste = ($this->adjust)('waste', [['stock_item_id' => $this->water->getKey(), 'qty' => '1']], ['department_id' => $housekeeping->getKey()]);

        expect($waste->department_id)->toBeNull();
    });

    it('corrects either way: a negative quantity takes out, a positive one may carry a cost', function (): void {
        ($this->openWith)('10', '50');

        $down = ($this->adjust)('correction', [['stock_item_id' => $this->water->getKey(), 'qty' => '-2']]);
        app(PostStockAdjustment::class)->handle($down, $this->by);
        $up = ($this->adjust)('correction', [['stock_item_id' => $this->water->getKey(), 'qty' => '8', 'unit_cost' => '80']]);
        app(PostStockAdjustment::class)->handle($up, $this->by);

        // (8 × 50 + 8 × 80) / 16 = 65
        expect(levelOf($this->water, $this->store))->toBe('16.000')
            ->and($this->water->refresh()->avg_cost)->toBe('65.0000')
            ->and(fn () => ($this->adjust)('correction', [['stock_item_id' => $this->water->getKey(), 'qty' => '0']]))
            ->toThrow(ValidationException::class, 'Line 1: enter a quantity other than zero.');
    });

    it('refuses to take out more than is in stock when negative stock is off, and leaves the draft as it was', function (): void {
        app(UpdateSetting::class)->handle('inventory.allow_negative_stock', false, SettingScope::Global);
        ($this->openWith)('2', '50');
        $waste = ($this->adjust)('waste', [['stock_item_id' => $this->water->getKey(), 'qty' => '3']]);

        expect(fn () => app(PostStockAdjustment::class)->handle($waste, $this->by))
            ->toThrow(ValidationException::class, 'Not enough Bottled water 500 ml at Main store: 2 pcs in stock.')
            ->and($waste->refresh()->status)->toBe(StockDocStatus::Draft)
            ->and(levelOf($this->water, $this->store))->toBe('2.000');
    });
});

describe('transfers', function (): void {
    beforeEach(function (): void {
        ($this->openWith)('48', '50');
        $this->request = fn (array $lines): mixed => app(SaveStockTransfer::class)->handle(null, [
            'from_location_id' => $this->store->getKey(),
            'to_location_id' => $this->bar->getKey(),
            'lines' => $lines,
        ], $this->by);
    });

    it('takes stock out of the source when sent, and into the target when received', function (): void {
        $transfer = ($this->request)([['stock_item_id' => $this->water->getKey(), 'stock_item_unit_id' => $this->case->getKey(), 'qty_requested' => '1']]);
        expect($transfer->number)->toBe('TRF-000001')
            ->and($transfer->status)->toBe(TransferStatus::Requested)
            ->and($transfer->requested_by)->toBe($this->by->getKey());

        app(SendStockTransfer::class)->handle($transfer, [], $this->by);
        expect(levelOf($this->water, $this->store))->toBe('24.000')
            ->and(levelOf($this->water, $this->bar))->toBe('0.000')
            ->and($transfer->refresh()->status)->toBe(TransferStatus::Sent)
            ->and($transfer->lines()->sole()->qty_sent)->toBe('1.000');

        app(ReceiveStockTransfer::class)->handle($transfer, [], $this->by);
        expect(levelOf($this->water, $this->bar))->toBe('24.000')
            ->and($transfer->refresh()->status)->toBe(TransferStatus::Received)
            ->and(StockMovement::query()->where('type', Type::TransferVariance->value)->exists())->toBeFalse()
            ->and($this->water->refresh()->avg_cost)->toBe('50.0000');
    });

    it('sends what the sender confirms and posts any shortfall on arrival as a transfer difference', function (): void {
        $transfer = ($this->request)([['stock_item_id' => $this->water->getKey(), 'qty_requested' => '20']]);
        $line = $transfer->lines()->sole();

        app(SendStockTransfer::class)->handle($transfer, [$line->getKey() => '12'], $this->by);
        app(ReceiveStockTransfer::class)->handle($transfer, [$line->getKey() => '10'], $this->by);

        $variance = StockMovement::query()->where('type', Type::TransferVariance->value)->sole();
        expect(levelOf($this->water, $this->store))->toBe('36.000')
            ->and(levelOf($this->water, $this->bar))->toBe('10.000')
            ->and($variance->quantity)->toBe('-2.000')
            ->and($variance->stock_location_id)->toBe($this->bar->getKey())
            ->and($line->refresh()->qty_received)->toBe('10.000');
    });

    it('needs something to send, and a different target', function (): void {
        $transfer = ($this->request)([['stock_item_id' => $this->water->getKey(), 'qty_requested' => '2']]);

        expect(fn () => app(SendStockTransfer::class)->handle($transfer, [$transfer->lines()->value('id') => '0'], $this->by))
            ->toThrow(ValidationException::class, 'Send at least one item, or cancel the transfer.')
            ->and(fn () => app(SaveStockTransfer::class)->handle(null, [
                'from_location_id' => $this->store->getKey(),
                'to_location_id' => $this->store->getKey(),
                'lines' => [['stock_item_id' => $this->water->getKey(), 'qty_requested' => '1']],
            ], $this->by))->toThrow(ValidationException::class, 'Stock can\'t be transferred to the location it comes from.');
    });

    it('cancels only a request, receives only a sent transfer, and never edits one that is on its way', function (): void {
        $transfer = ($this->request)([['stock_item_id' => $this->water->getKey(), 'qty_requested' => '2']]);

        expect(fn () => app(ReceiveStockTransfer::class)->handle($transfer, [], $this->by))
            ->toThrow(ValidationException::class, 'TRF-000001 is Requested, so it can\'t be received.');

        app(SendStockTransfer::class)->handle($transfer, [], $this->by);

        expect(fn () => app(CancelStockTransfer::class)->handle($transfer, $this->by))
            ->toThrow(ValidationException::class, 'TRF-000001 is Sent, so it can\'t be cancelled.')
            ->and(fn () => app(SaveStockTransfer::class)->handle($transfer, [
                'from_location_id' => $this->store->getKey(),
                'to_location_id' => $this->bar->getKey(),
                'lines' => [['stock_item_id' => $this->water->getKey(), 'qty_requested' => '9']],
            ], $this->by))->toThrow(ValidationException::class, 'TRF-000001 is Sent, so it can\'t be changed.');
    });

    it('receives a transfer even when the target is below zero and negative stock is off', function (): void {
        app(UpdateSetting::class)->handle('inventory.allow_negative_stock', true, SettingScope::Global);
        $sale = ($this->adjust)('waste', [['stock_item_id' => $this->water->getKey(), 'qty' => '30']], ['stock_location_id' => $this->bar->getKey()]);
        app(PostStockAdjustment::class)->handle($sale, $this->by);
        app(UpdateSetting::class)->handle('inventory.allow_negative_stock', false, SettingScope::Global);
        $transfer = ($this->request)([['stock_item_id' => $this->water->getKey(), 'qty_requested' => '10']]);
        $line = $transfer->lines()->sole();

        app(SendStockTransfer::class)->handle($transfer, [], $this->by);
        app(ReceiveStockTransfer::class)->handle($transfer, [$line->getKey() => '8'], $this->by);

        expect(levelOf($this->water, $this->bar))->toBe('-22.000');
    });
});
