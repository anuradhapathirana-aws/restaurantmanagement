<?php

use App\Core\Enums\SettingScope;
use App\Core\Settings\Actions\UpdateSetting;
use App\Modules\Inventory\Enums\StockMovementType as Type;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();
    $this->bar = StockLocation::query()->where('code', 'BAR')->sole();

    // Any saved row stands in for the document line a movement comes from.
    $this->post = function (array $entries, bool $isSale = false): array {
        return DB::transaction(fn (): array => app(StockLedger::class)->post($entries, null, $isSale));
    };
    $this->source = fn (): Department => Department::query()->create(['code' => 'SRC'.fake()->unique()->numberBetween(1, 99999), 'name' => 'Source']);
    $this->entry = fn (StockLocation $at, Type $type, string $qty, ?string $cost = null): StockEntry => new StockEntry(
        $this->water->getKey(), $at->getKey(), $type, $qty, ($this->source)(), $cost,
    );
});

function onHand(StockItem $item, StockLocation $at): string
{
    return (string) StockLevel::query()->where('stock_item_id', $item->getKey())->where('stock_location_id', $at->getKey())->value('on_hand');
}

it('keeps the weighted average cost across receipts and locations', function (): void {
    ($this->post)([($this->entry)($this->store, Type::Purchase, '10', '100')]);
    ($this->post)([($this->entry)($this->bar, Type::Purchase, '30', '140')]);

    $item = $this->water->refresh();
    // (10 × 100 + 30 × 140) / 40 = 130
    expect($item->avg_cost)->toBe('130.0000')
        ->and($item->last_cost)->toBe('140.0000')
        ->and(onHand($item, $this->store))->toBe('10.000')
        ->and(onHand($item, $this->bar))->toBe('30.000');
});

it('moves stock out at the current average without changing it, and stores the cost of the moment', function (): void {
    ($this->post)([($this->entry)($this->store, Type::Purchase, '24', '95.5')]);

    [$out] = ($this->post)([($this->entry)($this->store, Type::Waste, '-3')]);

    expect($out->unit_cost)->toBe('95.5000')
        ->and($out->total_cost)->toBe('-286.50')
        ->and($this->water->refresh()->avg_cost)->toBe('95.5000')
        ->and(onHand($this->water, $this->store))->toBe('21.000');
});

it('takes the new cost as the average when stock was at or below zero', function (): void {
    ($this->post)([($this->entry)($this->store, Type::Purchase, '5', '100')]);
    ($this->post)([($this->entry)($this->store, Type::Sale, '-8')], isSale: true);
    ($this->post)([($this->entry)($this->store, Type::Purchase, '10', '120')]);

    expect($this->water->refresh()->avg_cost)->toBe('120.0000')
        ->and(onHand($this->water, $this->store))->toBe('7.000');
});

it('keeps the level equal to the sum of its movements', function (): void {
    ($this->post)([
        ($this->entry)($this->store, Type::Purchase, '48', '100'),
        ($this->entry)($this->store, Type::TransferOut, '-12'),
        ($this->entry)($this->bar, Type::TransferIn, '12'),
        ($this->entry)($this->bar, Type::Sale, '-2.5'),
    ]);

    foreach ([$this->store, $this->bar] as $at) {
        $sum = StockMovement::query()->where('stock_item_id', $this->water->getKey())->where('stock_location_id', $at->getKey())->sum('quantity');
        expect((float) onHand($this->water, $at))->toBe((float) $sum);
    }
});

it('refuses a document that would go below zero when negative stock is off, but never blocks a sale', function (): void {
    app(UpdateSetting::class)->handle('inventory.allow_negative_stock', false, SettingScope::Global);
    ($this->post)([($this->entry)($this->store, Type::Purchase, '2', '100')]);

    expect(fn () => ($this->post)([($this->entry)($this->store, Type::Waste, '-3')]))
        ->toThrow(ValidationException::class, 'Not enough Bottled water 500 ml at Main store: 2 pcs in stock.');

    ($this->post)([($this->entry)($this->store, Type::Sale, '-3')], isSale: true);
    expect(onHand($this->water, $this->store))->toBe('-1.000');
});

it('allows a document to go below zero by default', function (): void {
    ($this->post)([($this->entry)($this->store, Type::Waste, '-1')]);

    expect(onHand($this->water, $this->store))->toBe('-1.000');
});

it('writes a movement once for the same source, item and type, so a retry does nothing new', function (): void {
    $entry = ($this->entry)($this->store, Type::Purchase, '6', '100');

    ($this->post)([$entry]);
    $again = ($this->post)([$entry]);

    expect($again)->toBe([])
        ->and(StockMovement::query()->count())->toBe(1)
        ->and(onHand($this->water, $this->store))->toBe('6.000');
});

it('never changes or deletes a movement', function (): void {
    [$movement] = ($this->post)([($this->entry)($this->store, Type::Purchase, '6', '100')]);

    expect(fn () => $movement->update(['quantity' => '7']))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class);
});

it('puts a movement before the business day cutoff on the day before', function (): void {
    $source = ($this->source)();
    [$late] = ($this->post)([new StockEntry($this->water->getKey(), $this->store->getKey(), Type::Sale, '-1', $source, occurredAt: now()->setDate(2026, 12, 9)->setTime(1, 30))], isSale: true);
    [$day] = ($this->post)([new StockEntry($this->water->getKey(), $this->store->getKey(), Type::Sale, '-1', ($this->source)(), occurredAt: now()->setDate(2026, 12, 9)->setTime(4, 30))], isSale: true);

    expect($late->business_date->toDateString())->toBe('2026-12-08')
        ->and($day->business_date->toDateString())->toBe('2026-12-09');
});
