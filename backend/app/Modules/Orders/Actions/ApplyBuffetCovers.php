<?php

namespace App\Modules\Orders\Actions;

use App\Core\Enums\OrderType;
use App\Models\User;
use App\Modules\Menu\Enums\GuestKind;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderLineKind;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns a buffet order's session and guest counters into its cover lines (spec §4, the
 * prototype's buffetSync). Called by Send and Hold (F5, F13) inside their transaction, before
 * RecalculateOrder.
 *
 * - One line per guest kind with guests: adults first, then children, at the top of the order.
 * - The quantity is the counter; 0 removes the line. Covers of another session are removed.
 * - A new line copies the cover dish's Buffet price and tax (CLAUDE.md, Money); a line that
 *   stays keeps the price it was charged at.
 * - Covers go to no station and print no ticket, so they stay pending and follow the counters
 *   until the order is paid. A cover line that goes (a counter at 0, another session) is
 *   voided, never deleted (order lines are kept), and the change is logged with the counts
 *   before and after.
 * - The session and both cover dishes must be what the POS menu offers: active, a buffet
 *   cover, sold at the order's outlet (MenuForTerminal).
 */
final class ApplyBuffetCovers
{
    public const MAX_GUESTS = 99;

    /** @throws ValidationException */
    public function handle(Order $order, string $sessionId, int $adults, int $children, User $by): void
    {
        $this->refuseClosed($order);
        foreach (['adults' => $adults, 'children' => $children] as $field => $count) {
            if ($count < 0 || $count > self::MAX_GUESTS) {
                throw ValidationException::withMessages([$field => 'Enter 0 to '.self::MAX_GUESTS.' guests.']);
            }
        }

        $session = BuffetSession::query()->active()
            ->where('outlet_id', $order->outlet_id)
            ->with('rates.menuItem.prices', 'rates.menuItem.taxRate')
            ->find($sessionId);
        $sold = fn (?MenuItem $item): bool => $item !== null && $item->is_active && $item->kind === MenuItemKind::BuffetCover
            && MenuItemOutlet::query()->where('menu_item_id', $item->getKey())->where('outlet_id', $order->outlet_id)->exists();
        if ($session === null || $session->rates->count() < 2 || ! $session->rates->every(fn ($r): bool => $sold($r->menuItem))) {
            throw ValidationException::withMessages(['buffet_session_id' => 'This buffet session is not available. Refresh the menu and try again.']);
        }

        DB::transaction(function () use ($order, $session, $adults, $children, $by): void {
            // Lock first, then read: paid or voided by another terminal since the check above is refused.
            Order::query()->whereKey($order->getKey())->lockForUpdate()->first();
            $order->refresh();
            $this->refuseClosed($order);
            $before = $order->only(['buffet_session_id', 'adults', 'children']);
            $removed = [];

            $covers = $order->lines()
                ->where('kind', OrderLineKind::BuffetCover)
                ->where('status', '!=', LineStatus::Voided)
                ->lockForUpdate()
                ->get();

            $wanted = [];
            foreach ([GuestKind::Adult->value => $adults, GuestKind::Child->value => $children] as $kind => $count) {
                $rate = $session->rates->first(fn ($r): bool => $r->guest_kind === GuestKind::from($kind));
                $wanted[$kind] = ['item' => $rate->menuItem, 'count' => $count];
            }

            $kept = [];
            foreach ($covers as $line) {
                $want = $wanted[$line->guest_kind?->value] ?? null;
                if ($want === null || $want['count'] === 0 || $line->menu_item_id !== $want['item']->getKey() || isset($kept[$line->guest_kind->value])) {
                    $removed[] = "{$line->item_code} × {$line->quantity}";
                    $line->forceFill(['status' => LineStatus::Voided, 'voided_at' => now()])->save();

                    continue;
                }
                $kept[$line->guest_kind->value] = $line;
            }

            $top = [];
            foreach ($wanted as $kind => ['item' => $item, 'count' => $count]) {
                if ($count === 0) {
                    continue;
                }
                $line = $kept[$kind] ?? $this->newCover($order, $item, GuestKind::from($kind), $by);
                $line->quantity = $count;
                $line->line_total = (string) BigDecimal::of($line->unit_price)->multipliedBy($count);
                $top[] = $line;
            }

            // Every other line, voided covers too, after the covers: each line gets its own position.
            $topIds = array_filter(array_map(fn (OrderLine $l): ?string => $l->getKey(), $top));
            $others = $order->lines()->whereNotIn('id', $topIds)->orderBy('position')->get();
            foreach ([...$top, ...$others] as $position => $line) {
                $line->position = $position;
                $line->save();
            }

            $order->forceFill([
                'buffet_session_id' => $session->getKey(),
                'adults' => $adults,
                'children' => $children,
                'guests' => $adults + $children,
            ])->save();

            if ($removed !== []) {
                activity('orders')->performedOn($order)->causedBy($by)->event('buffet_covers_removed')
                    ->withProperties(['before' => $before, 'after' => $order->only(['buffet_session_id', 'adults', 'children']), 'removed' => $removed])
                    ->log("Buffet covers changed on {$order->number}");
            }
        });
    }

    /** @throws ValidationException */
    private function refuseClosed(Order $order): void
    {
        if ($order->order_type !== OrderType::Buffet || in_array($order->status, [OrderStatus::Paid, OrderStatus::Voided], true)) {
            throw ValidationException::withMessages(['buffet_session_id' => 'Buffet guests can only be changed on an open buffet order.']);
        }
    }

    private function newCover(Order $order, MenuItem $item, GuestKind $kind, User $by): OrderLine
    {
        return $order->lines()->make([
            'menu_item_id' => $item->getKey(),
            'kind' => OrderLineKind::BuffetCover,
            'guest_kind' => $kind,
            'item_code' => $item->code,
            'item_name' => $item->name,
            'station_id' => null,
            'unit_price' => $item->priceFor($order->outlet_id, OrderType::Buffet),
            'modifiers_total' => '0',
            'tax_rate_id' => $item->tax_rate_id,
            'tax_rate' => $item->taxRate->rate,
            'status' => LineStatus::Pending,
            'created_by' => $by->getKey(),
        ]);
    }
}
