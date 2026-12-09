<?php

namespace App\Modules\Tables\Listeners;

use App\Modules\Orders\Events\OrderPaid;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\TableReservation;

/**
 * A seated reservation's bill is paid (architecture-plan §3.2): the booking is completed. Billing
 * marks its advance used in the same transaction.
 */
final class CompleteReservationOfPaidOrder
{
    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        if ($order->table_reservation_id === null) {
            return;
        }

        $reservation = TableReservation::query()->whereKey($order->table_reservation_id)->where('status', ReservationStatus::Seated)->lockForUpdate()->first();
        if ($reservation === null) {
            return;
        }

        $reservation->forceFill(['status' => ReservationStatus::Completed])->save();
        activity('tables')->performedOn($reservation)->event('reservation_completed')
            ->withProperties(['reservation' => $reservation->number, 'order' => $order->number])
            ->log("Reservation {$reservation->number} completed, order {$order->number} paid");
        ReservationsChanged::dispatch($reservation->outlet_id);
    }
}
