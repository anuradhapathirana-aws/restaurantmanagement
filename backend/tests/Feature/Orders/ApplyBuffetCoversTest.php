<?php

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\MenuItemPrice;
use App\Modules\Orders\Actions\ApplyBuffetCovers;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderLineKind;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Database\Seeders\BuffetSessionSeeder;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([CoreSeeder::class, MenuSeeder::class, BuffetSessionSeeder::class]);
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    $this->user = User::factory()->create();
    $this->lunch = BuffetSession::query()->where('name', 'Lunch')->value('id');
    $this->dinner = BuffetSession::query()->where('name', 'Dinner')->value('id');
    $this->order = Order::query()->create([
        'outlet_id' => $this->terminal->outlet_id,
        'number' => 'A-0001',
        'order_type' => OrderType::Buffet,
        'status' => OrderStatus::Open,
        'terminal_id' => $this->terminal->id,
        'opened_by' => $this->user->id,
        'service_rate' => '10.00',
    ]);
    $this->covers = fn (): array => $this->order->lines()->where('status', '!=', LineStatus::Voided)->orderBy('position')->get()
        ->map(fn (OrderLine $l): string => "{$l->position} {$l->item_code} {$l->item_name} × {$l->quantity} {$l->unit_price} {$l->line_total}")->all();
});

/** A drink already on the order, as Send would have written it. */
function addDrink(Order $order, int $position = 0): OrderLine
{
    $lime = MenuItem::query()->where('code', '603')->sole();

    return $order->lines()->create([
        'menu_item_id' => $lime->id, 'position' => $position, 'item_code' => $lime->code, 'item_name' => $lime->name,
        'unit_price' => $lime->base_price, 'quantity' => 1, 'line_total' => $lime->base_price,
        'tax_rate_id' => $lime->tax_rate_id, 'tax_rate' => '18.00', 'status' => LineStatus::Sent, 'created_by' => test()->user->id,
    ]);
}

it('writes the covers at the top, adults first, with the counts, price, tax and no station', function (): void {
    $drink = addDrink($this->order);

    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 2, 1, $this->user);

    expect(($this->covers)())->toBe([
        '0 801 Lunch buffet, adult × 2 3500.00 7000.00',
        '1 802 Lunch buffet, child × 1 1800.00 1800.00',
        "2 603 {$drink->item_name} × 1 {$drink->unit_price} {$drink->line_total}",
    ]);
    $adult = $this->order->lines()->where('position', 0)->sole();
    expect([$adult->kind, $adult->guest_kind->value, $adult->station_id, $adult->tax_rate, $adult->status])
        ->toBe([OrderLineKind::BuffetCover, 'adult', null, '18.00', LineStatus::Pending])
        ->and($this->order->fresh()->only(['buffet_session_id', 'adults', 'children', 'guests']))
        ->toBe(['buffet_session_id' => $this->lunch, 'adults' => 2, 'children' => 1, 'guests' => 3]);
});

it('follows the counters: a new count changes the quantity and 0 voids the line, logged', function (): void {
    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 2, 1, $this->user);

    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 3, 0, $this->user);

    expect(($this->covers)())->toBe(['0 801 Lunch buffet, adult × 3 3500.00 10500.00'])
        ->and($this->order->fresh()->guests)->toBe(3)
        ->and($this->order->lines()->where('item_code', '802')->sole()->only(['status', 'quantity']))->toBe(['status' => LineStatus::Voided, 'quantity' => 1]);
    $log = Activity::query()->where('log_name', 'orders')->sole();
    expect([$log->event, $log->causer_id, $log->properties['removed'], $log->properties['before']['children'], $log->properties['after']['children']])
        ->toEqual(['buffet_covers_removed', $this->user->id, ['802 × 1'], 1, 0]);
});

it('numbers every line once, a voided cover too', function (): void {
    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 1, 0, $this->user);
    $this->order->lines()->update(['status' => LineStatus::Voided]);
    addDrink($this->order, 1);

    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 2, 0, $this->user);

    expect($this->order->lines()->orderBy('position')->pluck('position')->all())->toBe([0, 1, 2]);
});

it('swaps the covers to the new session\'s dishes and prices', function (): void {
    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 2, 1, $this->user);

    app(ApplyBuffetCovers::class)->handle($this->order, $this->dinner, 2, 1, $this->user);

    expect(($this->covers)())->toBe([
        '0 803 Dinner buffet, adult × 2 4500.00 9000.00',
        '1 804 Dinner buffet, child × 1 2200.00 2200.00',
    ])->and($this->order->fresh()->buffet_session_id)->toBe($this->dinner);
});

it('charges the Buffet price of the cover dish and keeps a line\'s price when the dish price changes', function (): void {
    $adult = MenuItem::query()->where('code', '801')->sole();
    MenuItemPrice::query()->create(['menu_item_id' => $adult->id, 'order_type' => OrderType::Buffet, 'price' => '3800']);
    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 1, 0, $this->user);

    MenuItemPrice::query()->where('menu_item_id', $adult->id)->update(['price' => '9999']);
    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 2, 0, $this->user);

    expect(($this->covers)())->toBe(['0 801 Lunch buffet, adult × 2 3800.00 7600.00']);
});

it('adds service charge and VAT on the covers, as the prototype\'s totals', function (): void {
    app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 2, 1, $this->user);

    app(RecalculateOrder::class)->handle($this->order);

    expect($this->order->fresh()->only(['subtotal', 'service_amount', 'tax_amount', 'total']))
        ->toBe(['subtotal' => '8800.00', 'service_amount' => '880.00', 'tax_amount' => '1742.40', 'total' => '11422.40']);
});

it('refuses a session it can\'t use', function (Closure $session): void {
    expect(fn () => app(ApplyBuffetCovers::class)->handle($this->order, $session(), 1, 0, $this->user))
        ->toThrow(ValidationException::class, 'This buffet session is not available. Refresh the menu and try again.');
})->with([
    'switched off' => [function (): string {
        BuffetSession::query()->whereKey(test()->lunch)->update(['is_active' => false]);

        return test()->lunch;
    }],
    'another outlet\'s' => [fn (): string => BuffetSession::query()->create(['outlet_id' => Outlet::factory()->create()->id, 'name' => 'Brunch', 'starts_at' => '09:00', 'ends_at' => '11:00'])->id],
    'its cover dish switched off' => [function (): string {
        MenuItem::query()->where('code', '802')->update(['is_active' => false]);

        return test()->lunch;
    }],
    'its cover dish not sold here' => [function (): string {
        MenuItemOutlet::query()->where('menu_item_id', MenuItem::query()->where('code', '801')->value('id'))->delete();

        return test()->lunch;
    }],
]);

it('refuses counts outside 0 to 99 and orders that aren\'t open buffet orders', function (): void {
    expect(fn () => app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 100, 0, $this->user))
        ->toThrow(ValidationException::class, 'Enter 0 to 99 guests.');

    $this->order->update(['status' => OrderStatus::Paid]);
    expect(fn () => app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 1, 0, $this->user))
        ->toThrow(ValidationException::class, 'Buffet guests can only be changed on an open buffet order.');

    $this->order->update(['status' => OrderStatus::Open, 'order_type' => OrderType::Takeaway]);
    expect(fn () => app(ApplyBuffetCovers::class)->handle($this->order, $this->lunch, 1, 0, $this->user))
        ->toThrow(ValidationException::class, 'Buffet guests can only be changed on an open buffet order.');
});
