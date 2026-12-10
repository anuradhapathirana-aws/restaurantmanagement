<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Billing\Models\Reason;
use App\Modules\Inventory\Actions\LinkRetailStock;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\ReturnStockForVoids;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\TakeStockForSales;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Jobs\DeductStockForOrderLines;
use App\Modules\Inventory\Jobs\ReturnStockForVoidedLines;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockReports;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Station;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Printing\Transport\PrinterTransport;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\ReasonSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

/*
 * F14 retail sales (inventory-plan §6). The seeded bottled water (a bought-in item made at the bar)
 * tracks stock from BEV-WATER500; the bar station takes stock from BAR, and the outlet's default
 * stock location is BAR too. 24 bottles are opened at the bar at LKR 50 each.
 */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, ReasonSeeder::class, InventorySeeder::class]);
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    $this->bar = StockLocation::query()->where('code', 'BAR')->sole();
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->waterItem = MenuItem::query()->where('barcode', $this->water->barcode)->sole();
    $this->hoppers = MenuItem::query()->where('code', '104')->sole();

    $storekeeper = signInAs('storekeeper');
    app(PostStockAdjustment::class)->handle(app(SaveStockAdjustment::class)->handle(null, [
        'type' => 'opening', 'stock_location_id' => $this->bar->getKey(),
        'lines' => [['stock_item_id' => $this->water->getKey(), 'qty' => '24', 'unit_cost' => '50']],
    ], $storekeeper), $storekeeper);

    // Tickets print on the sync test queue: to no printer.
    app()->instance(PrinterTransport::class, new class implements PrinterTransport
    {
        public function send(Printer $printer, string $bytes): void {}
    });
    Sanctum::actingAs($this->terminal);
    $this->manager = rsStaff('manager', '5555');
    $this->cashier = ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => rsStaff('cashier', '1111')->id, 'pin' => '1111'])->json('data.session')];
});

function rsStaff(string $role, string $pin): User
{
    $user = User::factory()->create(['pin' => $pin]);
    $user->assignRole($role);
    $user->outlets()->attach(test()->terminal->outlet_id);

    return $user;
}

/** Sends a takeaway order of 2 bottled water and 1 Egg Hoppers; returns the Send body. */
function rsSend(int $water = 2): array
{
    $body = [
        'order_id' => (string) Str::ulid(),
        'order_type' => 'takeaway',
        'lines' => [
            ['id' => (string) Str::ulid(), 'menu_item_id' => test()->waterItem->id, 'quantity' => $water],
            ['id' => (string) Str::ulid(), 'menu_item_id' => test()->hoppers->id, 'quantity' => 1],
        ],
    ];
    rsWrite('orders/send', $body)->assertOk();

    return $body;
}

function rsWrite(string $uri, array $body): TestResponse
{
    return test()->postJson("api/{$uri}", $body, [...test()->cashier, 'Idempotency-Key' => (string) Str::ulid()]);
}

function rsApprove(array $body): string
{
    $reason = Reason::query()->where('label', $body['action'] === 'void_order' ? 'Entered by mistake' : 'Wrong item entered')->value('id');

    return test()->postJson('api/approvals', ['pin' => '5555', 'reason_id' => $reason, ...$body], test()->cashier)->assertCreated()->json('data.id');
}

function rsOnHand(StockLocation $location): string
{
    return StockLevel::query()->where('stock_item_id', test()->water->id)->where('stock_location_id', $location->id)->value('on_hand') ?? '0.000';
}

describe('Send', function (): void {
    it('takes a bought-in item from the station\'s stock location and sets the line\'s cost', function (): void {
        $body = rsSend();

        $sale = StockMovement::query()->where('type', StockMovementType::Sale)->sole();
        $waterLine = OrderLine::query()->findOrFail($body['lines'][0]['id']);
        expect($sale->only(['stock_item_id', 'stock_location_id', 'quantity', 'unit_cost', 'total_cost', 'source_type', 'source_id']))->toBe([
            'stock_item_id' => $this->water->id, 'stock_location_id' => $this->bar->id, 'quantity' => '-2.000',
            'unit_cost' => '50.0000', 'total_cost' => '-100.00', 'source_type' => 'order_line', 'source_id' => $waterLine->id,
        ])
            ->and($sale->occurred_at->equalTo($waterLine->sent_at))->toBeTrue()
            ->and($waterLine->cost_total)->toBe('100.00')
            ->and(OrderLine::query()->findOrFail($body['lines'][1]['id'])->cost_total)->toBeNull()
            ->and(rsOnHand($this->bar))->toBe('22.000');
    });

    it('queues the work on the inventory queue, after the Send', function (): void {
        Queue::fake();

        $body = rsSend();

        Queue::assertPushedOn('inventory', DeductStockForOrderLines::class, fn (DeductStockForOrderLines $job): bool => collect($job->lineIds)->sort()->values()->all() === collect($body['lines'])->pluck('id')->sort()->values()->all());
        expect(StockMovement::query()->where('type', StockMovementType::Sale)->exists())->toBeFalse();
    });

    it('takes it once when the job runs again', function (): void {
        $body = rsSend();

        (new DeductStockForOrderLines(array_column($body['lines'], 'id')))->handle(app(TakeStockForSales::class));
        OrderLine::query()->whereKey($body['lines'][0]['id'])->update(['cost_total' => null]); // a retry after a crash between the two writes
        (new DeductStockForOrderLines(array_column($body['lines'], 'id')))->handle(app(TakeStockForSales::class));

        expect(StockMovement::query()->where('type', StockMovementType::Sale)->count())->toBe(1)
            ->and(rsOnHand($this->bar))->toBe('22.000')
            ->and(OrderLine::query()->findOrFail($body['lines'][0]['id'])->cost_total)->toBe('100.00');
    });

    it('takes it from the outlet\'s default stock location when the station has none', function (): void {
        Station::query()->where('code', 'bar')->update(['stock_location_id' => null]);
        Outlet::query()->whereKey($this->terminal->outlet_id)->update(['default_stock_location_id' => $this->store->id]);

        rsSend();

        expect(StockMovement::query()->where('type', StockMovementType::Sale)->sole()->stock_location_id)->toBe($this->store->id)
            ->and(rsOnHand($this->store))->toBe('-2.000');
    });

    it('skips the line when neither has a stock location, and leaves its cost empty', function (): void {
        Station::query()->where('code', 'bar')->update(['stock_location_id' => null]);
        Outlet::query()->whereKey($this->terminal->outlet_id)->update(['default_stock_location_id' => null]);

        $body = rsSend();

        expect(StockMovement::query()->where('type', StockMovementType::Sale)->exists())->toBeFalse()
            ->and(OrderLine::query()->findOrFail($body['lines'][0]['id'])->cost_total)->toBeNull();
    });

    it('counts a skipped sale as not deducted until it is voided or a week old', function (): void {
        rsSend(); // deducted: the bar station takes from BAR
        Station::query()->where('code', 'bar')->update(['stock_location_id' => null]);
        Outlet::query()->whereKey($this->terminal->outlet_id)->update(['default_stock_location_id' => null]);

        $skipped = rsSend();
        $voided = rsSend();
        $lineId = $voided['lines'][0]['id'];
        $approval = rsApprove(['action' => 'void_line', 'order_id' => $voided['order_id'], 'line_id' => $lineId]);
        rsWrite("orders/{$voided['order_id']}/lines/{$lineId}/void", ['approval_id' => $approval])->assertOk();

        // Only the water line of the skipped order: the hoppers don't track stock, the voided line needs nothing.
        expect(StockReports::notDeducted()->pluck('id')->all())->toBe([$skipped['lines'][0]['id']]);

        $this->travel(StockReports::NOT_DEDUCTED_DAYS + 1)->days();
        expect(StockReports::notDeducted()->count())->toBe(0);
    });

    it('never blocks a sale, even with negative stock not allowed', function (): void {
        app(UpdateSetting::class)->handle('inventory.allow_negative_stock', false, SettingScope::Global);

        rsSend(30);

        expect(rsOnHand($this->bar))->toBe('-6.000');
    });

    it('takes nothing for an item that does not track stock', function (): void {
        $this->waterItem->forceFill(['track_stock' => false])->save();

        rsSend();

        expect(StockMovement::query()->where('type', StockMovementType::Sale)->exists())->toBeFalse();
    });
});

describe('voids', function (): void {
    it('gives a voided bought-in line back to where it was taken from', function (): void {
        $body = rsSend();
        $lineId = $body['lines'][0]['id'];
        $approval = rsApprove(['action' => 'void_line', 'order_id' => $body['order_id'], 'line_id' => $lineId]);

        rsWrite("orders/{$body['order_id']}/lines/{$lineId}/void", ['approval_id' => $approval])->assertOk();

        $back = StockMovement::query()->where('type', StockMovementType::SaleReversal)->sole();
        expect($back->only(['stock_location_id', 'quantity', 'source_id']))->toBe(['stock_location_id' => $this->bar->id, 'quantity' => '2.000', 'source_id' => $lineId])
            ->and(rsOnHand($this->bar))->toBe('24.000');
    });

    it('gives back every sent bought-in line of a voided order, once', function (): void {
        $body = rsSend();
        $approval = rsApprove(['action' => 'void_order', 'order_id' => $body['order_id']]);

        rsWrite("orders/{$body['order_id']}/void", ['approval_id' => $approval])->assertOk();
        (new ReturnStockForVoidedLines([$body['lines'][0]['id']]))->handle(app(ReturnStockForVoids::class));

        expect(StockMovement::query()->where('type', StockMovementType::SaleReversal)->count())->toBe(1)
            ->and(rsOnHand($this->bar))->toBe('24.000');
    });

    it('balances a void whose deduction has not run yet', function (): void {
        Queue::fake([DeductStockForOrderLines::class]);
        $body = rsSend();
        $lineId = $body['lines'][0]['id'];
        $approval = rsApprove(['action' => 'void_line', 'order_id' => $body['order_id'], 'line_id' => $lineId]);

        rsWrite("orders/{$body['order_id']}/lines/{$lineId}/void", ['approval_id' => $approval])->assertOk();

        expect(StockMovement::query()->where('source_id', $lineId)->pluck('quantity', 'type')->all())
            ->toEqual(['sale' => '-2.000', 'sale_reversal' => '2.000'])
            ->and(rsOnHand($this->bar))->toBe('24.000');
    });
});

describe('Track stock', function (): void {
    beforeEach(function (): void {
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->cola = StockItem::query()->where('code', 'BEV-COLA330')->sole();
        $this->recipes = fn (): array => Recipe::query()->where('recipeable_id', $this->waterItem->id)->orderBy('version')
            ->with('lines')->get()->map(fn (Recipe $r): array => [$r->version, $r->is_active, $r->lines->sole()->stock_item_id])->all();
    });

    it('was turned on for the seeded bought-in items, with a one-line recipe of 1 pcs', function (): void {
        $line = Recipe::query()->where('recipeable_id', $this->waterItem->id)->sole()->lines()->sole();

        expect($this->waterItem->track_stock)->toBeTrue()
            ->and($line->only(['stock_item_id', 'quantity', 'unit_id']))->toBe(['stock_item_id' => $this->water->id, 'quantity' => '1.000', 'unit_id' => $this->water->base_unit_id]);
    });

    it('makes a new recipe version for another stock item and keeps the old one', function (): void {
        app(LinkRetailStock::class)->handle($this->waterItem, true, $this->cola->id, $this->admin);
        app(LinkRetailStock::class)->handle($this->waterItem, true, $this->cola->id, $this->admin); // no change

        expect(($this->recipes)())->toBe([[1, false, $this->water->id], [2, true, $this->cola->id]])
            ->and(Activity::query()->where('log_name', 'inventory')->where('subject_id', $this->waterItem->id)->sole()->description)
            ->toBe("{$this->waterItem->code} Bottled water (500 ml) takes stock from BEV-COLA330 Cola can 330 ml");
    });

    it('switches the recipe off when turned off', function (): void {
        app(LinkRetailStock::class)->handle($this->waterItem, false, null, $this->admin);

        expect($this->waterItem->refresh()->track_stock)->toBeFalse()
            ->and(($this->recipes)())->toBe([[1, false, $this->water->id]])
            ->and(LinkRetailStock::stockItemOf($this->waterItem))->toBeNull();
    });

    it('refuses what it cannot track', function (string $field, string $message, Closure $call): void {
        expect(fn () => $call())->toThrow(ValidationException::class, $message);
    })->with([
        'no stock item' => ['stock_item_id', LinkRetailStock::NO_STOCK_ITEM, fn () => app(LinkRetailStock::class)->handle(test()->waterItem, true, null, test()->admin)],
        'a stock item that is not bought-in' => ['stock_item_id', LinkRetailStock::BAD_STOCK_ITEM, function () {
            $flour = StockItem::query()->create([
                'code' => 'DRY-FLOUR', 'name' => 'Flour', 'stock_category_id' => test()->water->stock_category_id,
                'kind' => 'ingredient', 'base_unit_id' => test()->water->base_unit_id,
            ]);

            return app(LinkRetailStock::class)->handle(test()->waterItem, true, $flour->id, test()->admin);
        }],
    ]);

    it('turns tracking off for an item that is no longer bought-in', function (): void {
        $this->waterItem->forceFill(['kind' => 'drink'])->save();

        app(LinkRetailStock::class)->handle($this->waterItem, true, $this->water->id, $this->admin);

        expect($this->waterItem->refresh()->track_stock)->toBeFalse();
    });
});
