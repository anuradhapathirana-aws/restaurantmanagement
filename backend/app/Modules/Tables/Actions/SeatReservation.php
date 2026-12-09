<?php

namespace App\Modules\Tables\Actions;

use App\Core\Enums\OrderType;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Models\Advance;
use App\Modules\Orders\Actions\RecalculateOrder;
use App\Modules\Orders\Actions\StartOrder;
use App\Modules\Orders\Events\OrderChanged;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Support\Reservations;
use App\Modules\Tables\Support\Seating;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Guests arrived, seat them" (spec §8, prototype res-seat): a dine-in order opens on the booked
 * tables with the guest's name, phone, note, the party size and the advance, so the cart shows
 * Balance due. Only today's bookings, with tables, all of them free now.
 */
final class SeatReservation
{
    public const OCCUPIED = 'Table %s is occupied right now. Seat the guests when it is free, or move the booking to another table.';

    public const OTHER_DAY = 'This booking is for another day. Seat the guests on the day.';

    public const NO_TABLE = 'This booking has no table yet. Change its tables first.';

    public function __construct(
        private readonly StartOrder $start,
        private readonly RecalculateOrder $recalculate,
    ) {}

    /** @throws ValidationException */
    public function handle(TableReservation $reservation, Terminal $terminal, User $by): Order
    {
        return DB::transaction(function () use ($reservation, $terminal, $by): Order {
            $locked = Reservations::lockBooked($reservation, $terminal->outlet_id);
            if (! CarbonImmutable::instance($locked->reserved_for)->timezone((string) config('app.timezone'))->isToday()) {
                throw ValidationException::withMessages(['reservation' => self::OTHER_DAY]);
            }

            $held = Reservations::tablesOf($locked);
            if ($held->isEmpty()) {
                throw ValidationException::withMessages(['reservation' => self::NO_TABLE]);
            }
            $tables = Seating::lock($terminal->outlet_id, $held->modelKeys())->keyBy('id');
            $busy = $held->filter(fn ($t): bool => $tables[$t->getKey()]->status !== TableStatus::Free);
            if ($busy->isNotEmpty()) {
                throw ValidationException::withMessages(['reservation' => sprintf(self::OCCUPIED, $busy->pluck('code')->implode(', '))]);
            }

            $advance = Advance::query()->whereMorphedTo('advanceable', $locked)->where('status', AdvanceStatus::Held)->lockForUpdate()->first();

            $order = $this->start->handle($terminal, $by, OrderType::DineIn);
            $order->fill([
                'guests' => $locked->guests,
                'guest_privacy' => $locked->guest_privacy,
                'customer_id' => $locked->customer_id,
                'customer_name' => $locked->guest_name,
                'customer_phone' => $locked->guest_phone,
                'note' => $locked->note,
                'table_reservation_id' => $locked->getKey(),
                'advance_applied' => $advance->amount ?? '0',
            ])->save();
            foreach ($held as $i => $table) {
                Seating::seat($order, $tables[$table->getKey()], primary: $i === 0);
            }
            $advance?->forceFill(['used_on_order_id' => $order->getKey()])->save();
            $this->recalculate->handle($order);

            $locked->forceFill(['status' => ReservationStatus::Seated, 'seated_at' => now(), 'seated_order_id' => $order->getKey()])->save();

            activity('tables')->performedOn($locked)->causedBy($by)->event('reservation_seated')
                ->withProperties(['reservation' => $locked->number, 'order' => $order->number, 'tables' => $held->pluck('code')->all(), 'terminal' => $terminal->code])
                ->log("Reservation {$locked->number} seated, order {$order->number}");
            OrderChanged::dispatch($order->outlet_id, $order->getKey());
            ReservationsChanged::dispatch($terminal->outlet_id);

            return $order;
        });
    }
}
