<?php

namespace App\Modules\Tables\Listeners;

use App\Modules\Orders\Events\OrderVoided;
use App\Modules\Tables\Support\Seating;

/**
 * A voided order's tables are free again (spec §9: "The table is freed."). Runs inside the void's
 * transaction, so the tables and the order change together.
 */
final class FreeTablesOfVoidedOrder
{
    public function handle(OrderVoided $event): void
    {
        $order = $event->order;
        $tables = Seating::tablesOf($order);
        if ($tables->isEmpty()) {
            return;
        }

        Seating::release($order, Seating::lock($order->outlet_id, $tables->modelKeys()));
    }
}
