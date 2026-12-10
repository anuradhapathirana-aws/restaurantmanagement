<?php

use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\SaveStockTransfer;
use App\Modules\Inventory\Filament\Clusters\StockReports\Pages\MovementSummary;
use App\Modules\Inventory\Filament\Clusters\StockReports\Pages\ReorderList;
use App\Modules\Inventory\Filament\Clusters\StockReports\Pages\StockOnHand;
use App\Modules\Inventory\Filament\Clusters\StockReports\Pages\WasteAndIssues;
use App\Modules\Inventory\Filament\Pages\StockOverview;
use App\Modules\Inventory\Filament\Resources\StockItems\Pages\StockItemCard;
use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockItemLocation;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockReports;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

/*
 * F14 session 5: the Inventory overview, the stock reports, the stock card and the nightly check
 * (inventory-plan §8, §9.1). Bottled water opens at 24 in BAR and 100 in MAIN-STORE at LKR 50.
 */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->by = signInAs('storekeeper');
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();
    $this->bar = StockLocation::query()->where('code', 'BAR')->sole();

    $this->adjust = function (string $type, StockLocation $at, string $qty, array $extra = []): void {
        app(PostStockAdjustment::class)->handle(app(SaveStockAdjustment::class)->handle(null, [
            'type' => $type, 'stock_location_id' => $at->getKey(), 'note' => $type === 'opening' ? null : 'Test',
            'lines' => [['stock_item_id' => $this->water->getKey(), 'qty' => $qty, 'unit_cost' => '50']],
            ...$extra,
        ], $this->by), $this->by);
    };
    ($this->adjust)('opening', $this->bar, '24');
    ($this->adjust)('opening', $this->store, '100');
    $this->level = fn (StockLocation $at): StockLevel => StockLevel::query()
        ->where('stock_item_id', $this->water->getKey())->where('stock_location_id', $at->getKey())->sole();
});

/** The CSV a report page would download, with the filters it has. */
function reportCsv(mixed $component): string
{
    ob_start();
    $component->instance()->downloadCsv()->sendContent();

    return (string) ob_get_clean();
}

describe('overview', function (): void {
    it('lands the storekeeper on the overview, with the cards and the value of each location', function (): void {
        $this->get(StockOverview::getUrl())->assertOk()
            ->assertSee(['Stock value', 'Low stock', 'Sales not deducted', 'Waste this week', 'Open transfers']);

        Livewire::test(StockOverview::class)
            ->assertCanSeeTableRecords([$this->bar, $this->store])
            ->assertSee(StockDocumentForm::money('6200'));
    });

    it('adds up stock value, waste this week, low stock and open transfers', function (): void {
        $lowBefore = StockReports::lowStockItems();

        ($this->adjust)('waste', $this->bar, '13'); // BAR: 11, below its reorder level of 12
        ($this->adjust)('department_issue', $this->store, '2', ['department_id' => Department::query()->value('id')]);
        app(SaveStockTransfer::class)->handle(null, [
            'from_location_id' => $this->store->getKey(), 'to_location_id' => $this->bar->getKey(),
            'lines' => [['stock_item_id' => $this->water->getKey(), 'qty_requested' => '12']],
        ], $this->by);

        // (11 + 98) × 50; waste only (not the department issue): 13 × 50
        expect(StockReports::totalValue())->toBe('5450.00')
            ->and(StockReports::wasteThisWeek())->toBe('650.00')
            ->and(StockReports::lowStockItems())->toBe($lowBefore + 1)
            ->and(StockReports::openTransfers())->toBe(1);
    });

    it('keeps the overview from cashiers and the reports from people without inventory.reports', function (): void {
        signInAs('cashier');
        $this->get(StockOverview::getUrl())->assertForbidden();
        $this->get(StockOnHand::getUrl())->assertForbidden();
    });
});

describe('stock card', function (): void {
    it('shows the item\'s ledger with the balance at each location after every movement', function (): void {
        ($this->adjust)('waste', $this->bar, '3');
        ($this->adjust)('waste', $this->store, '10');

        $this->get(StockItemResource::getUrl('card', ['record' => $this->water]))->assertOk()
            ->assertSee(['Details', 'Stock card', 'On hand: Bar 21 pcs']);

        $records = Livewire::test(StockItemCard::class, ['record' => $this->water->getKey()])->instance()->getTableRecords();
        $balances = collect($records->items())->map(fn (StockMovement $m): string => $m->location->code.' '.$m->type->value.' '.$m->getAttribute('balance'));

        // Newest first; each location keeps its own running balance.
        expect($balances->all())->toBe([
            'MAIN-STORE waste 90.000',
            'BAR waste 21.000',
            'MAIN-STORE opening 100.000',
            'BAR opening 24.000',
        ]);
    });

    it('keeps the running balance when the card is filtered', function (): void {
        ($this->adjust)('waste', $this->bar, '3');

        Livewire::test(StockItemCard::class, ['record' => $this->water->getKey()])
            ->filterTable('type', ['waste'])
            ->assertCountTableRecords(1)
            ->assertTableColumnStateSet('balance', '21 pcs', StockMovement::query()->where('type', 'waste')->sole());
    });
});

describe('reports', function (): void {
    it('opens every report for the storekeeper', function (string $page): void {
        $this->get($page::getUrl())->assertOk()->assertSee('Download CSV');
    })->with([StockOnHand::class, MovementSummary::class, WasteAndIssues::class, ReorderList::class]);

    it('lists stock on hand per location with its value, narrowed by the link\'s filters', function (): void {
        Livewire::test(StockOnHand::class)
            ->assertCanSeeTableRecords([($this->level)($this->bar), ($this->level)($this->store)])
            ->assertSee('Total '.StockDocumentForm::money('6200'));

        Livewire::withQueryParams(['filters' => ['stock_location_id' => ['value' => $this->bar->getKey()]]])
            ->test(StockOnHand::class)
            ->assertCanSeeTableRecords([($this->level)($this->bar)])
            ->assertCanNotSeeTableRecords([($this->level)($this->store)])
            ->assertSee('Total '.StockDocumentForm::money('1200'));
    });

    it('sums the period: opening and the movements by kind add up to closing', function (): void {
        ($this->adjust)('waste', $this->bar, '3');
        $this->travel(2)->days();
        ($this->adjust)('waste', $this->bar, '1');
        ($this->adjust)('correction', $this->bar, '5');

        $component = Livewire::test(MovementSummary::class)
            ->filterTable('period', ['from' => now()->toDateString(), 'until' => now()->toDateString()])
            ->filterTable('stock_location_id', $this->bar->getKey());
        $row = collect($component->instance()->getTableRecords()->items())->sole();

        expect([$row->opening, $row->used, $row->adjusted, $row->received, $row->closing])
            ->toBe(['21.000', '-1.000', '5.000', '0.000', '25.000']);
    });

    it('lists waste and issues as positive amounts, and nothing else', function (): void {
        ($this->adjust)('waste', $this->bar, '3');
        ($this->adjust)('department_issue', $this->store, '2', ['department_id' => Department::query()->value('id')]);

        $component = Livewire::test(WasteAndIssues::class)
            ->assertCountTableRecords(2)
            ->assertSee('Total '.StockDocumentForm::money('250'));

        $csv = reportCsv($component);
        expect($csv)->toContain('"Business day",When,"Item code",Item,What')
            ->and($csv)->toContain(',Waste,ADJ-')
            ->and($csv)->toContain(',3,pcs,150.00,')
            ->and($csv)->toContain('Department issue');
    });

    it('lists what to reorder: the reorder quantity, else up to par', function (): void {
        ($this->adjust)('waste', $this->bar, '14'); // BAR: 10, reorder at 12, par 48
        $setting = StockItemLocation::query()->where('stock_item_id', $this->water->getKey())->where('stock_location_id', $this->bar->getKey())->sole();

        Livewire::test(ReorderList::class)
            ->assertCanSeeTableRecords([$setting])
            ->assertTableColumnStateSet('to_order', '38 pcs', $setting);

        $setting->update(['reorder_qty' => '24']);
        Livewire::test(ReorderList::class)->assertTableColumnStateSet('to_order', '24 pcs', $setting);
    });

    it('keeps a typed formula as text in the CSV', function (): void {
        $this->water->update(['name' => '=HYPERLINK("x")']);

        expect(reportCsv(Livewire::test(StockOnHand::class)))->toContain(",\"'=HYPERLINK(\"\"x\"\")\",");
    });
});

describe('nightly check', function (): void {
    it('passes when every level matches the ledger', function (): void {
        $this->artisan('inventory:check-levels')->expectsOutput('Every stock level matches the ledger.')->assertSuccessful();
    });

    it('logs a level changed outside the ledger, and a ledger with no level', function (): void {
        Log::spy();
        DB::table('stock_levels')->where('stock_location_id', $this->bar->getKey())->update(['on_hand' => 30]);
        DB::table('stock_levels')->where('stock_location_id', $this->store->getKey())->delete();

        $this->artisan('inventory:check-levels')->assertFailed();

        Log::shouldHaveReceived('error')->twice();
        Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context): bool => $context['location'] === 'BAR' && $context['level'] === '30' && $context['ledger'] === '24');
    });

    it('runs every night', function (): void {
        $events = collect(app(Schedule::class)->events())->filter(fn ($event): bool => str_contains((string) $event->command, 'inventory:check-levels'));

        expect($events)->toHaveCount(1)
            ->and($events->first()->expression)->toBe('30 3 * * *');
    });
});
