<?php

use App\Core\Enums\OrderType;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Menu\Models\MenuCategory;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\TaxRate;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;

beforeEach(function (): void {
    $this->terminal = Terminal::factory()->create();
    $this->user = User::factory()->create();
    $this->vat = TaxRate::query()->create(['name' => 'VAT 18%', 'rate' => '18.00', 'is_default' => true]);
    $category = MenuCategory::query()->create(['name' => 'Sri Lankan', 'colour_light' => '#BF5F1A', 'colour_dark' => '#E58C4C']);
    $this->item = MenuItem::query()->create(['menu_category_id' => $category->id, 'code' => '101', 'name' => 'Chicken Kottu', 'kind' => 'dish', 'base_price' => '1650', 'tax_rate_id' => $this->vat->id]);
});

function orderWith(array $lines, array $attributes = []): Order
{
    $order = Order::query()->create([
        'outlet_id' => test()->terminal->outlet_id,
        'number' => 'A-'.random_int(1000, 9999),
        'order_type' => OrderType::DineIn,
        'status' => OrderStatus::Open,
        'terminal_id' => test()->terminal->id,
        'opened_by' => test()->user->id,
        'service_rate' => '10.00',
        ...$attributes,
    ]);
    foreach ($lines as $i => [$unit, $mods, $qty, $disc, $status]) {
        $order->lines()->create([
            'menu_item_id' => test()->item->id, 'position' => $i, 'item_code' => '101', 'item_name' => 'Chicken Kottu',
            'unit_price' => $unit, 'modifiers_total' => $mods, 'quantity' => $qty, 'discount_percent' => $disc,
            'line_total' => '0', 'tax_rate_id' => test()->vat->id, 'tax_rate' => '18.00', 'status' => $status, 'created_by' => test()->user->id,
        ]);
    }

    return $order;
}

it('writes the prototype totals, each line\'s discount and the tax line; voided lines don\'t count', function (): void {
    $order = orderWith([
        ['1650', '350', 1, '10', LineStatus::Sent],
        ['750', '0', 3, '0', LineStatus::Pending],
        ['550', '0', 1, '0', LineStatus::Pending],
        ['9999', '0', 1, '0', LineStatus::Voided],
    ]);

    app(RecalculateOrder::class)->handle($order);

    $order->refresh();
    expect([$order->subtotal, $order->line_discount_total, $order->service_amount, $order->tax_amount, $order->total, $order->balance_due])
        ->toBe(['4800.00', '200.00', '460.00', '910.80', '5970.80', '5970.80'])
        ->and($order->lines()->first()->only(['discount_amount', 'line_total']))->toBe(['discount_amount' => '200.00', 'line_total' => '1800.00'])
        ->and($order->taxLines()->sole()->only(['taxable_amount', 'tax_amount']))->toBe(['taxable_amount' => '5060.00', 'tax_amount' => '910.80']);
});

it('keeps the stored totals of a paid order, so a setting change never alters a past bill', function (): void {
    $order = orderWith([['1650', '0', 1, '0', LineStatus::Sent]], ['status' => OrderStatus::Paid, 'total' => '1.00']);

    app(RecalculateOrder::class)->handle($order);

    expect($order->fresh()->total)->toBe('1.00');
});
