<?php

namespace App\Modules\Tables\Actions;

use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Models\Advance;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\TableReservation;

/**
 * A seated reservation's order was cleared or voided (spec §8, prototype restoreReservation): the
 * booking is Reserved again with its advance, which comes off that order. Inside the caller's
 * transaction. Returns the booking's number for the toast ("RS-0012 is reserved again with its
 * advance."), or null when the order wasn't a seated booking.
 */
final class ReopenReservation
{
    public function handle(Order $order): ?string
    {
        if ($order->table_reservation_id === null) {
            return null;
        }

        $reservation = TableReservation::query()->whereKey($order->table_reservation_id)->lockForUpdate()->first();
        if ($reservation === null || $reservation->status !== ReservationStatus::Seated || $reservation->seated_order_id !== $order->getKey()) {
            return null;
        }

        Advance::query()->where('used_on_order_id', $order->getKey())->where('status', AdvanceStatus::Held)->update(['used_on_order_id' => null, 'updated_at' => now()]);
        $reservation->forceFill(['status' => ReservationStatus::Booked, 'seated_at' => null, 'seated_order_id' => null])->save();

        activity('tables')->performedOn($reservation)->event('reservation_reopened')
            ->withProperties(['reservation' => $reservation->number, 'order' => $order->number])
            ->log("Reservation {$reservation->number} is reserved again, order {$order->number} closed");
        ReservationsChanged::dispatch($reservation->outlet_id);

        return $reservation->number;
    }
}
