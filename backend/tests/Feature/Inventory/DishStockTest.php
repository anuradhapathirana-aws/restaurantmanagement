<?php

use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Models\Reason;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\TakeStockForSales;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Jobs\DeductStockForOrderLines;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Printing\Transport\PrinterTransport;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\ReasonSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

/*
 * F15 dish sales (inventory-plan §4, §6) with the seeded sample recipes (InventorySeeder): Chicken
 * Kottu without its protein, its Protein options, and the Boiled egg extra of Rice & Curry. The
 * kitchen station takes stock from KITCHEN, where opening stock sets these costs per base unit:
 * roti 0.10, onion 0.20, leeks 0.30, carrot 0.25, oil 0.50, chicken 1.50, egg 40, curry sauce 0.40.
 */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, ReasonSeeder::class, InventorySeeder::class]);
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    $this->kitchen = StockLocation::query()->where('code', 'KITCHEN')->sole();
    $this->kottu = MenuItem::query()->where('name', 'Chicken Kottu')->sole();

    $manager = signInAs('manager');
    $costs = ['ING-ROTI' => '0.10', 'ING-ONION' => '0.20', 'ING-LEEKS' => '0.30', 'ING-CARROT' => '0.25', 'ING-OIL' => '0.50', 'ING-CHICKEN' => '1.50', 'ING-EGG' => '40', 'PRP-CURRY' => '0.40'];
    app(PostStockAdjustment::class)->handle(app(SaveStockAdjustment::class)->handle(null, [
        'type' => 'opening', 'stock_location_id' => $this->kitchen->getKey(),
        'lines' => collect($costs)->map(fn (string $cost, string $code): array => [
            'stock_item_id' => StockItem::query()->where('code', $code)->value('id'), 'qty' => $code === 'ING-EGG' ? '100' : '5000', 'unit_cost' => $cost,
        ])->values()->all(),
    ], $manager), $manager);

    app()->instance(PrinterTransport::class, new class implements PrinterTransport
    {
        public function send(Printer $printer, string $bytes): void {}
    });
    Sanctum::actingAs($this->terminal);
    $this->cashier = ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => dsStaff('cashier', '1111')->id, 'pin' => '1111'])->json('data.session')];
    dsStaff('manager', '5555');
});

function dsStaff(string $role, string $pin): User
{
    $user = User::factory()->create(['pin' => $pin]);
    $user->assignRole($role);
    $user->outlets()->attach(test()->terminal->outlet_id);

    return $user;
}

function dsWrite(string $uri, array $body): TestResponse
{
    return test()->postJson("api/{$uri}", $body, [...test()->cashier, 'Idempotency-Key' => (string) Str::ulid()]);
}

/** The option of that name in the dish's group of that name. */
function dsOption(MenuItem $dish, string $group, string $name): ?string
{
    return Modifier::query()->where('name', $name)
        ->whereIn('modifier_group_id', $dish->modifierGroups()->where('name', $group)->pluck('modifier_groups.id'))->value('id');
}

/** Sends one line (Spice level Mild where the dish asks for it); returns [order id, line id]. */
function dsSend(MenuItem $item, int $quantity, array $modifierIds = []): array
{
    $mild = dsOption($item, 'Spice level', 'Mild');
    if ($mild !== null) {
        $modifierIds[] = $mild;
    }
    $orderId = (string) Str::ulid();
    $lineId = (string) Str::ulid();
    dsWrite('orders/send', ['order_id' => $orderId, 'order_type' => 'takeaway', 'lines' => [
        ['id' => $lineId, 'menu_item_id' => $item->id, 'quantity' => $quantity, 'modifier_ids' => $modifierIds],
    ]])->assertOk();

    return [$orderId, $lineId];
}

/** @return array<string, string> stock item code => quantity of the movements of that type */
function dsMoved(StockMovementType $type): array
{
    return StockMovement::query()->with('stockItem')->where('type', $type)->get()
        ->mapWithKeys(fn (StockMovement $m): array => [$m->stockItem->code => $m->quantity])->sortKeys()->all();
}

function dsVoid(string $orderId, string $lineId, string $reason): void
{
    $approval = test()->postJson('api/approvals', [
        'pin' => '5555', 'action' => 'void_line', 'order_id' => $orderId, 'line_id' => $lineId,
        'reason_id' => Reason::query()->where('context', 'void_line')->where('label', $reason)->value('id'),
    ], test()->cashier)->assertCreated()->json('data.id');
    dsWrite("orders/{$orderId}/lines/{$lineId}/void", ['approval_id' => $approval])->assertOk();
}

it('takes the dish\'s recipe plus its option\'s, times the quantity, and sets the line\'s cost', function (): void {
    [, $lineId] = dsSend($this->kottu, 2, [dsOption($this->kottu, 'Protein', 'Chicken')]);

    // Per portion: 200 g roti, 33 g onion, 34.5 g leeks, 33 g carrot, 15 ml oil, 100 ml curry sauce, 120 g chicken.
    expect(dsMoved(StockMovementType::Sale))->toBe([
        'ING-CARROT' => '-66.000', 'ING-CHICKEN' => '-240.000', 'ING-LEEKS' => '-69.000', 'ING-OIL' => '-30.000',
        'ING-ONION' => '-66.000', 'ING-ROTI' => '-400.000', 'PRP-CURRY' => '-200.000',
    ])
        ->and(StockMovement::query()->where('type', StockMovementType::Sale)->pluck('stock_location_id')->unique()->all())->toBe([$this->kitchen->id])
        // 40.00 + 13.20 + 20.70 + 16.50 + 15.00 + 80.00 + 360.00
        ->and(OrderLine::query()->findOrFail($lineId)->cost_total)->toBe('545.40');
});

it('adds up a stock item the dish and its option both use', function (): void {
    dsSend($this->kottu, 1, [dsOption($this->kottu, 'Protein', 'Vegetable')]);

    // Carrot: 33 g in the kottu + 55 g in the option; leeks: 34.5 g + 57.5 g.
    expect(dsMoved(StockMovementType::Sale))->toMatchArray(['ING-CARROT' => '-88.000', 'ING-LEEKS' => '-92.000'])
        ->and(dsMoved(StockMovementType::Sale))->not->toHaveKey('ING-CHICKEN');
});

it('takes an option\'s recipe even when its dish has none', function (): void {
    $rice = MenuItem::query()->where('name', 'Rice & Curry, Chicken')->sole();
    expect($rice->track_stock)->toBeFalse();

    [, $lineId] = dsSend($rice, 3, [dsOption($rice, 'Extras', 'Boiled egg')]);

    expect(dsMoved(StockMovementType::Sale))->toBe(['ING-EGG' => '-3.000'])
        ->and(OrderLine::query()->findOrFail($lineId)->cost_total)->toBe('120.00');
});

it('takes nothing for a dish without a recipe and options without one', function (): void {
    [, $lineId] = dsSend(MenuItem::query()->where('name', 'Egg Hoppers (2)')->sole(), 1);

    expect(StockMovement::query()->where('type', StockMovementType::Sale)->exists())->toBeFalse()
        ->and(OrderLine::query()->findOrFail($lineId)->cost_total)->toBeNull();
});

it('takes a dish with options once when the job runs again', function (): void {
    [, $lineId] = dsSend($this->kottu, 1, [dsOption($this->kottu, 'Protein', 'Egg')]);

    OrderLine::query()->whereKey($lineId)->update(['cost_total' => null]); // a retry after a crash between the two writes
    (new DeductStockForOrderLines([$lineId]))->handle(app(TakeStockForSales::class));

    expect(StockMovement::query()->where('type', StockMovementType::Sale)->count())->toBe(7)
        ->and(dsMoved(StockMovementType::Sale)['ING-EGG'])->toBe('-2.000');
});

describe('void of a sent dish', function (): void {
    it('gives the stock back with a "back to stock" reason', function (): void {
        [$orderId, $lineId] = dsSend($this->kottu, 1, [dsOption($this->kottu, 'Protein', 'Chicken')]);

        dsVoid($orderId, $lineId, 'Wrong item entered');

        expect(dsMoved(StockMovementType::SaleReversal))->toBe([
            'ING-CARROT' => '33.000', 'ING-CHICKEN' => '120.000', 'ING-LEEKS' => '34.500', 'ING-OIL' => '15.000',
            'ING-ONION' => '33.000', 'ING-ROTI' => '200.000', 'PRP-CURRY' => '100.000',
        ]);
    });

    it('writes it off with a "written off" reason', function (): void {
        [$orderId, $lineId] = dsSend($this->kottu, 1, [dsOption($this->kottu, 'Protein', 'Chicken')]);

        dsVoid($orderId, $lineId, 'Customer changed mind');

        expect(StockMovement::query()->where('type', StockMovementType::SaleReversal)->exists())->toBeFalse()
            ->and(StockMovement::query()->where('type', StockMovementType::Sale)->count())->toBe(7);
    });

    it('writes it off when the reason says nothing about stock', function (): void {
        Reason::query()->where('label', 'Wrong item entered')->update(['stock_action' => null]);
        [$orderId, $lineId] = dsSend($this->kottu, 1, [dsOption($this->kottu, 'Protein', 'Chicken')]);

        dsVoid($orderId, $lineId, 'Wrong item entered');

        expect(StockMovement::query()->where('type', StockMovementType::SaleReversal)->exists())->toBeFalse();
    });
});

it('seeds what each void reason does to stock', function (): void {
    expect(Reason::query()->whereIn('context', ['void_line', 'void_order'])->orderBy('context')->orderBy('sort')->pluck('stock_action', 'label')->all())->toBe([
        'Customer changed mind' => 'waste', 'Wrong item entered' => 'return', 'Out of stock' => 'return',
        'Customer left' => 'waste', 'Entered by mistake' => 'return', 'Kitchen could not make it' => 'return',
    ])
        ->and(Reason::query()->where('context', 'discount')->whereNotNull('stock_action')->exists())->toBeFalse();
});
