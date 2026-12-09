<?php

namespace App\Modules\Tables\Actions;

use App\Core\Enums\OrderType;
use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Actions\StartOrder;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Tables\Support\Reservations;
use App\Modules\Tables\Support\Seating;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Merge tables (spec §6, prototype merge-do): the tables' orders become one bill on the first
 * occupied table in the order they were tapped. The other orders' lines move over, guests add up,
 * and those orders end as `merged` (never deleted). With no order on any of them, a new one sits
 * at all of them. Audited. "Tables T7 + T8 merged. One bill: LKR x."
 */
final class MergeTables
{
    public function __construct(
        private readonly StartOrder $start,
        private readonly RecalculateOrder $recalculate,
        private readonly SettingsRepository $settings,
    ) {}

    /** @param  list<string>  $tableIds  as tapped */
    public function handle(array $tableIds, Terminal $terminal, User $by): Order
    {
        $tableIds = array_values(array_unique($tableIds));
        if (count($tableIds) < 2) {
            throw ValidationException::withMessages(['tables' => 'Choose at least two tables to merge.']);
        }
        $guests = $this->settings->for($terminal)->int('orders.default_guests');

        return DB::transaction(function () use ($tableIds, $terminal, $by, $guests): Order {
            $tables = Seating::lock($terminal->outlet_id, $tableIds)->keyBy('id');

            /** @var array<string, Order> $orders order id => order, in tap order */
            $orders = [];
            foreach ($tableIds as $id) {
                $order = Seating::orderAt($tables[$id]);
                if ($order === null) {
                    Reservations::assertNotReservedToday($tables[$id], Reservations::RESERVED);
                }
                if ($order !== null) {
                    Seating::assertOpen($order);
                    SplitLock::assertOpen($order->getKey(), SplitLock::ITEMS);
                    if ($order->order_type !== OrderType::DineIn) {
                        throw ValidationException::withMessages(['tables' => 'Only dine-in orders can be merged.']);
                    }
                    $orders[$order->getKey()] ??= $order;
                }
            }

            $base = reset($orders) ?: null;
            if ($base === null) {
                $base = $this->start->handle($terminal, $by, OrderType::DineIn);
                $base->guests = $guests;
                $base->save();
            }

            $merged = [];
            foreach ($orders as $order) {
                if ($order->is($base)) {
                    continue;
                }
                $position = (int) OrderLine::query()->where('order_id', $base->getKey())->max('position');
                foreach ($order->lines()->orderBy('position')->get() as $line) {
                    $line->forceFill(['order_id' => $base->getKey(), 'position' => ++$position, 'moved_from_order_id' => $order->getKey()])->save();
                }
                $base->guests += $order->guests;
                Seating::release($order, Seating::tablesOf($order));
                $order->forceFill(['status' => OrderStatus::Merged, 'guests' => 0])->save();
                $this->recalculate->handle($order->refresh());
                $merged[] = $order->number;
                OrderChanged::dispatch($order->outlet_id, $order->getKey());
            }
            $base->save();

            $seated = Seating::tablesOf($base)->modelKeys();
            foreach ($tableIds as $id) {
                if (! in_array($id, $seated, true)) {
                    Seating::seat($base, $tables[$id]);
                }
            }
            Seating::markPrimary($base);
            $this->recalculate->handle($base->refresh());

            $codes = Seating::codes(Seating::tablesOf($base));
            activity('tables')->performedOn($base)->causedBy($by)->event('tables_merged')
                ->withProperties(['tables' => Seating::tablesOf($base)->pluck('code')->all(), 'merged_orders' => $merged, 'terminal' => $terminal->code])
                ->log("Tables {$codes} merged into order {$base->number}");
            OrderChanged::dispatch($base->outlet_id, $base->getKey());

            return $base;
        });
    }
}
