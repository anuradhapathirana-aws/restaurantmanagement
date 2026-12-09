<?php

namespace App\Modules\Tables\Listeners;

use App\Modules\Billing\Events\BillPrinted;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Support\Seating;

/** The tables of an order whose bill was printed show "Bill printed" (spec §10: purple on the floor plan). */
final class ShowBillPrinted
{
    public function handle(BillPrinted $event): void
    {
        $order = Order::query()->find($event->orderId);
        if ($order === null) {
            return;
        }

        DiningTable::query()->whereKey(Seating::tablesOf($order)->modelKeys())
            ->update(['status' => TableStatus::BillPrinted, 'updated_at' => now()]);
    }
}
