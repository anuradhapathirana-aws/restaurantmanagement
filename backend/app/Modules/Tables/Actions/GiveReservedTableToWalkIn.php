<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Support\Reservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Give table to a walk-in (spec §8, prototype res-walkin): the booking lets this table go and a new
 * order sits there now. The booking keeps its other tables, and needs a new one if it had only this:
 * "RS-0012 (Perera) needs a new table. Set it from Open orders."
 */
final class GiveReservedTableToWalkIn
{
    public function __construct(private readonly SeatTable $seat) {}

    /** @throws ValidationException */
    public function handle(TableReservation $reservation, DiningTable $table, Terminal $terminal, User $by): Order
    {
        return DB::transaction(function () use ($reservation, $table, $terminal, $by): Order {
            $locked = Reservations::lockBooked($reservation, $terminal->outlet_id);
            if (! Reservations::tablesOf($locked)->contains($table)) {
                throw ValidationException::withMessages(['table_id' => 'This booking no longer holds that table. Refresh and try again.']);
            }

            Reservations::release($locked, [$table->getKey()]);
            activity('tables')->performedOn($locked)->causedBy($by)->event('reservation_table_given')
                ->withProperties(['reservation' => $locked->number, 'table' => $table->code, 'terminal' => $terminal->code])
                ->log("Table {$table->code} of reservation {$locked->number} given to a walk-in");
            ReservationsChanged::dispatch($terminal->outlet_id);

            return $this->seat->handle($table, $terminal, $by);
        });
    }
}
