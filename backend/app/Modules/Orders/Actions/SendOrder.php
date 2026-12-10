<?php

namespace App\Modules\Orders\Actions;

use App\Core\Enums\OrderType;
use App\Core\Licensing\Modules;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Kitchen\Actions\CreateTicketsForOrder;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Menu\SellableItem;
use App\Modules\Menu\SellableItems;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderLineKind;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Events\OrderLinesSent;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Send to kitchen & bar (spec §5, prototype sendOrder). One transaction:
 *
 * 1. The order is locked, or made on its first Send: its number (A-0119), the terminal, the
 *    shift, the outlet's service rate for the type.
 * 2. A paid or voided order is refused; a bill-printed one opens again.
 * 3. The guest details (F3) and the order note.
 * 4. The unsent lines: each request line is priced from the server's menu, never the terminal's
 *    (CLAUDE.md, Money). A line already sent is left alone (a retry, or another terminal sent it).
 *    An unsent line the terminal no longer has is voided, never deleted.
 *    Each unsent line's Discount % (F9), checked against the cashier limit.
 * 5. Buffet covers from the counters (F4), tickets per station (Kitchen), totals.
 * 6. The order discount (F9), when the terminal sends one (null removes it), checked against the
 *    limit on the new totals; then the totals again.
 *
 * Printing and the displays hear of the tickets after the commit (TicketsSent); Inventory, when
 * on, hears of the sent lines (OrderLinesSent).
 */
final class SendOrder
{
    public const NOT_SOLD = 'A dish on this order is no longer sold here. Refresh the menu and try again.';

    public const NO_TABLE = 'Select a table first, then add dishes.';

    public const MERGED = 'This order was merged into another table. Open that table to carry on.';

    public const CLOSED = 'This table was released. Select a table again.';

    public function __construct(
        private readonly SellableItems $menu,
        private readonly StartOrder $start,
        private readonly ApplyOrderGuest $guest,
        private readonly ApplyBuffetCovers $covers,
        private readonly CreateTicketsForOrder $tickets,
        private readonly RecalculateOrder $recalculate,
        private readonly ApplyLineDiscount $lineDiscount,
        private readonly ApplyOrderDiscount $orderDiscount,
    ) {}

    /**
     * @param  array{order_id: string, order_type: string, note?: string|null, guest?: array<string, mixed>,
     *               buffet?: array{session_id: string, adults: int, children: int},
     *               discount?: array{type: string, value: string|int|float, reason_id?: string|null}|null, discount_approval_id?: string|null,
     *               lines: list<array{id: string, menu_item_id: string, quantity: int, modifier_ids?: list<string>, note?: string|null, discount_percent?: string|int|float|null, discount_approval_id?: string|null}>}  $data  validated (SendOrderRequest)
     * @return array{order: Order, tickets: Collection<int, KitchenTicket>}
     *
     * @throws ValidationException
     */
    public function handle(Terminal $terminal, User $by, array $data): array
    {
        $type = OrderType::from($data['order_type']);
        $priced = $this->price($terminal->outlet_id, $type, $data['lines']);

        return DB::transaction(function () use ($terminal, $by, $data, $type, $priced): array {
            $order = $this->openOrder($terminal, $by, $data['order_id'], $type);

            $this->guest->handle($order, $data['guest'] ?? [], $by);
            $order->note = self::clean($data['note'] ?? null);
            if ($order->status === OrderStatus::BillPrinted) {
                $order->status = OrderStatus::Open;
                $order->bill_printed_at = null;
            }
            $order->save();

            $this->writeLines($order, $terminal, $by, $priced);

            if ($type === OrderType::Buffet) {
                $buffet = $data['buffet'] ?? ['session_id' => '', 'adults' => 0, 'children' => 0];
                $this->covers->handle($order, $buffet['session_id'], (int) $buffet['adults'], (int) $buffet['children'], $by);
            }

            $tickets = $this->tickets->handle($order, $terminal, $by);
            if ($tickets->isNotEmpty()) {
                OrderLinesSent::dispatch($order->getKey(), $tickets->load('lines')->flatMap(fn (KitchenTicket $t) => $t->lines->pluck('order_line_id'))->map(fn ($id): string => (string) $id)->values()->all());
            }
            $this->recalculate->handle($order->refresh());

            if (array_key_exists('discount', $data)
                && $this->orderDiscount->handle($order, $data['discount'], $data['discount_approval_id'] ?? null, $terminal, $by)) {
                $this->recalculate->handle($order);
            }
            OrderChanged::dispatch($order->outlet_id, $order->getKey());

            return ['order' => $order->refresh(), 'tickets' => $tickets];
        });
    }

    /**
     * Each line with the dish as sold now, before anything is locked.
     *
     * @param  list<array{id: string, menu_item_id: string, quantity: int, modifier_ids?: list<string>, note?: string|null}>  $lines
     * @return list<array{line: array{id: string, menu_item_id: string, quantity: int, modifier_ids?: list<string>, note?: string|null}, item: SellableItem, options: list<array{id: string, group_name: string, name: string, price_delta: string}>}>
     *
     * @throws ValidationException
     */
    private function price(string $outletId, OrderType $type, array $lines): array
    {
        $items = $this->menu->at($outletId, $type, array_column($lines, 'menu_item_id'));
        $priced = [];

        foreach ($lines as $i => $line) {
            $item = $items[$line['menu_item_id']] ?? null;
            // On a buffet order the covers follow the counters (F4); a cover as an ordinary line would charge twice.
            if ($item === null || ($item->isBuffetCover && $type === OrderType::Buffet)) {
                throw ValidationException::withMessages(["lines.{$i}.menu_item_id" => self::NOT_SOLD]);
            }
            $options = $item->options($line['modifier_ids'] ?? []);
            if ($options === null) {
                throw ValidationException::withMessages(["lines.{$i}.modifier_ids" => "The options of {$item->name} have changed. Refresh the menu and try again."]);
            }
            $priced[] = ['line' => $line, 'item' => $item, 'options' => $options];
        }

        return $priced;
    }

    /** @throws ValidationException */
    private function openOrder(Terminal $terminal, User $by, string $orderId, OrderType $type): Order
    {
        $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();

        if ($order === null) {
            if ($type === OrderType::DineIn && Modules::enabled('Tables')) {
                // With tables, a dine-in order starts when its table is seated (F6).
                throw ValidationException::withMessages(['order_id' => self::NO_TABLE]);
            }

            return $this->start->handle($terminal, $by, $type, $orderId);
        }

        $refuse = fn (string $message) => throw ValidationException::withMessages(['order_id' => $message]);
        match (true) {
            $order->outlet_id !== $terminal->outlet_id => $refuse('This order belongs to another outlet.'),
            $order->status === OrderStatus::Paid => $refuse('This order is already paid.'),
            $order->status === OrderStatus::Voided => $refuse('This order was voided.'),
            $order->status === OrderStatus::Merged => $refuse(self::MERGED),
            $order->status === OrderStatus::Closed => $refuse(self::CLOSED),
            $order->order_type !== $type => $refuse("This order was sent as a {$order->order_type->getLabel()} order."),
            default => null,
        };

        return $order;
    }

    /**
     * @param  list<array{line: array{id: string, menu_item_id: string, quantity: int, modifier_ids?: list<string>, note?: string|null, discount_percent?: string|int|float|null, discount_approval_id?: string|null}, item: SellableItem, options: list<array{id: string, group_name: string, name: string, price_delta: string}>}>  $priced
     *
     * @throws ValidationException
     */
    private function writeLines(Order $order, Terminal $terminal, User $by, array $priced): void
    {
        $ids = array_map(fn (array $p): string => $p['line']['id'], $priced);
        $known = OrderLine::query()->whereKey($ids)->lockForUpdate()->get()->keyBy('id');
        if ($known->contains(fn (OrderLine $l): bool => $l->order_id !== $order->getKey())) {
            throw ValidationException::withMessages(['lines' => 'This order changed on another terminal. Refresh and try again.']);
        }

        $pending = $order->lines()
            ->where('status', LineStatus::Pending)
            ->where('kind', OrderLineKind::Item)
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $position = (int) $order->lines()->max('position') + 1;

        foreach ($priced as $n => ['line' => $input, 'item' => $item, 'options' => $options]) {
            $existing = $known->get($input['id']);
            if ($existing !== null && $existing->status !== LineStatus::Pending) {
                continue; // already sent (or voided): sent lines never change
            }
            SplitLock::assertOpen($order->getKey(), SplitLock::ITEMS, 'lines');

            $line = $existing ?? (new OrderLine)->forceFill([
                'id' => $input['id'],
                'order_id' => $order->getKey(),
                'kind' => OrderLineKind::Item,
                'status' => LineStatus::Pending,
                'position' => $position++,
                'created_by' => $by->getKey(),
            ]);
            $pending->forget($input['id']);

            $unit = $item->price;
            $modifiers = array_reduce($options, fn (BigDecimal $sum, array $o): BigDecimal => $sum->plus($o['price_delta']), BigDecimal::zero());
            $line->fill([
                'menu_item_id' => $item->id,
                'item_code' => $item->code,
                'item_name' => $item->name,
                'station_id' => $item->stationId,
                'unit_price' => $unit,
                'modifiers_total' => (string) $modifiers->toScale(2),
                'quantity' => $input['quantity'],
                'line_total' => (string) BigDecimal::of($unit)->plus($modifiers)->multipliedBy($input['quantity'])->toScale(2),
                'tax_rate_id' => $item->taxRateId,
                'tax_rate' => $item->taxRate,
                'note' => self::clean($input['note'] ?? null),
            ])->save();

            $line->modifiers()->delete(); // an unsent line's options are rewritten, never a sent line's
            foreach ($options as $i => $option) {
                $line->modifiers()->create([
                    'modifier_id' => $option['id'],
                    'group_name' => $option['group_name'],
                    'name' => $option['name'],
                    'price_delta' => $option['price_delta'],
                    'position' => $i,
                ]);
            }

            $this->lineDiscount->handle($line, (string) ($input['discount_percent'] ?? '0'), $input['discount_approval_id'] ?? null, $terminal, $by, "lines.{$n}.discount_percent");
        }

        // Unsent lines the terminal no longer has (removed before Send): voided, never deleted.
        foreach ($pending as $gone) {
            $gone->forceFill(['status' => LineStatus::Voided, 'voided_at' => now()])->save();
        }
    }

    private static function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
