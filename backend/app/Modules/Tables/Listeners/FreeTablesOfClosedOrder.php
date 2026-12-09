<?php

namespace App\Modules\Tables\Listeners;

use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Orders\Events\OrderVoided;
use App\Modules\Tables\Support\Seating;

/**
 * A voided or paid order's tables are free again (spec §9: "The table is freed."; spec §10: "Paid.
 * Table T2 is free again."). Runs inside the void's or payment's transaction, so the tables and
 * the order change together.
 */
final class FreeTablesOfClosedOrder
{
    public function handle(OrderVoided|OrderPaid $event): void
    {
        $order = $event->order;
        $tables = Seating::tablesOf($order);
        if ($tables->isEmpty()) {
            return;
        }

        Seating::release($order, Seating::lock($order->outlet_id, $tables->modelKeys()));
    }
}
