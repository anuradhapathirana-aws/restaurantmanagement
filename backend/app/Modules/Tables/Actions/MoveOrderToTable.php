<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Support\Reservations;
use App\Modules\Tables\Support\Seating;
use Illuminate\Support\Facades\DB;

/**
 * Move table (spec §6, context bar): the order leaves all its tables for one free table.
 * "Order A-0119 moved from T2 to T4."
 */
final class MoveOrderToTable
{
    /** @return array{order: Order, from: string} */
    public function handle(Order $order, DiningTable $to, Terminal $terminal, User $by): array
    {
        return DB::transaction(function () use ($order, $to, $terminal, $by): array {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->sole();
            Seating::assertOpen($locked);
            $current = Seating::tablesOf($locked);
            $tables = Seating::lock($terminal->outlet_id, [...$current->modelKeys(), $to->getKey()])->keyBy('id');
            $dest = $tables[$to->getKey()];
            Seating::assertFree($dest);
            Reservations::assertNotReservedToday($dest, Seating::NOT_FREE);

            $from = Seating::codes($current);
            Seating::release($locked, $tables->only($current->modelKeys())->values());
            Seating::seat($locked, $dest, primary: true);

            activity('tables')->performedOn($locked)->causedBy($by)->event('table_moved')
                ->withProperties(['from' => $current->pluck('code')->all(), 'to' => $dest->code, 'terminal' => $terminal->code])
                ->log("Order {$locked->number} moved from {$from} to {$dest->code}");
            OrderChanged::dispatch($locked->outlet_id, $locked->getKey());

            return ['order' => $locked, 'from' => $from];
        });
    }
}
