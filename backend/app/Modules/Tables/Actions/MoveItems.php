<?php

namespace App\Modules\Tables\Actions;

use App\Core\Enums\OrderType;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Support\SplitLock;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Actions\StartOrder;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Support\Seating;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Move items (table split, spec §6, prototype split-do): some of an order's items go to another
 * table, free (a new order sits there) or occupied (they join its bill). A whole line moves; part
 * of a line splits it, with its price, tax and options copied. Sent items keep their ticket and
 * nothing prints again. Only what the server has moves (F6 D3). An order left with nothing is
 * closed and its tables freed. "3 items moved from T2 to T4."
 */
final class MoveItems
{
    public function __construct(
        private readonly StartOrder $start,
        private readonly RecalculateOrder $recalculate,
    ) {}

    /**
     * @param  array<string, int>  $moves  line id => how many to move
     * @return array{from: Order, to: Order, count: int, from_tables: string, to_table: string}
     */
    public function handle(Order $order, array $moves, DiningTable $to, Terminal $terminal, User $by): array
    {
        $moves = array_filter($moves, fn (int $q): bool => $q > 0);
        if ($moves === []) {
            throw ValidationException::withMessages(['moves' => 'Choose the items to move.']);
        }

        return DB::transaction(function () use ($order, $moves, $to, $terminal, $by): array {
            $from = Order::query()->whereKey($order->getKey())->lockForUpdate()->sole();
            Seating::assertOpen($from);
            SplitLock::assertOpen($from->getKey(), SplitLock::ITEMS);
            $current = Seating::tablesOf($from);
            if ($current->contains('id', $to->getKey())) {
                throw ValidationException::withMessages(['table' => 'Choose another table to move the items to.']);
            }
            $tables = Seating::lock($terminal->outlet_id, [...$current->modelKeys(), $to->getKey()])->keyBy('id');
            $dest = $tables[$to->getKey()];

            $target = Seating::orderAt($dest);
            if ($target === null) {
                Seating::assertFree($dest);
                $target = $this->start->handle($terminal, $by, OrderType::DineIn);
                $target->guests = 1;
                $target->save();
                Seating::seat($target, $dest, primary: true);
            } else {
                Seating::assertOpen($target);
                SplitLock::assertOpen($target->getKey(), SplitLock::ITEMS);
            }

            $lines = OrderLine::query()->where('order_id', $from->getKey())->whereKey(array_keys($moves))
                ->where('status', '!=', LineStatus::Voided)->with('modifiers')->lockForUpdate()->get()->keyBy('id');
            if ($lines->count() !== count($moves)) {
                throw ValidationException::withMessages(['moves' => 'This order changed on another terminal. Refresh and try again.']);
            }

            $position = (int) OrderLine::query()->where('order_id', $target->getKey())->max('position');
            $count = 0;
            foreach ($moves as $id => $quantity) {
                $line = $lines[$id];
                if ($quantity > $line->quantity) {
                    throw ValidationException::withMessages(['moves' => 'This order changed on another terminal. Refresh and try again.']);
                }
                $count += $quantity;
                if ($quantity === $line->quantity) {
                    $line->forceFill(['order_id' => $target->getKey(), 'position' => ++$position, 'moved_from_order_id' => $from->getKey()])->save();

                    continue;
                }
                $line->forceFill(['quantity' => $line->quantity - $quantity])->save();
                $copy = $line->replicate();
                $copy->forceFill(['order_id' => $target->getKey(), 'quantity' => $quantity, 'position' => ++$position, 'moved_from_order_id' => $from->getKey()])->save();
                foreach ($line->modifiers as $modifier) {
                    $modifier->replicate()->forceFill(['order_line_id' => $copy->getKey()])->save();
                }
            }

            $fromTables = Seating::codes($current);
            $this->recalculate->handle($from->refresh());
            $this->recalculate->handle($target->refresh());
            if (! $from->lines()->where('status', '!=', LineStatus::Voided)->exists()) {
                Seating::release($from, $tables->only($current->modelKeys())->values());
                $from->forceFill(['status' => OrderStatus::Closed])->save();
            }

            activity('tables')->performedOn($from)->causedBy($by)->event('items_moved')
                ->withProperties(['to_order' => $target->number, 'to_table' => $dest->code, 'lines' => $moves, 'terminal' => $terminal->code])
                ->log("{$count} item(s) moved from {$fromTables} to {$dest->code}");
            OrderChanged::dispatch($from->outlet_id, $from->getKey());
            OrderChanged::dispatch($target->outlet_id, $target->getKey());

            return ['from' => $from, 'to' => $target, 'count' => $count, 'from_tables' => $fromTables, 'to_table' => $dest->code];
        });
    }
}
