<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Support\Reservations;
use App\Modules\Tables\Support\Seating;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Change tables (spec §8, owner D3): gives a booking other tables, e.g. after its table went to a
 * walk-in, or off a table that is still occupied. The same checks as booking: a table, enough
 * seats, no clash with another booking (its own hold is left out). "RS-0012 is now at T5 + T6."
 */
final class ChangeReservationTables
{
    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * @param  list<string>  $tableIds
     *
     * @throws ValidationException
     */
    public function handle(TableReservation $reservation, array $tableIds, Terminal $terminal, User $by): TableReservation
    {
        $tableIds = array_values(array_unique($tableIds));
        if ($tableIds === []) {
            throw ValidationException::withMessages(['table_ids' => BookReservation::NO_TABLE]);
        }
        $holdMinutes = Reservations::holdMinutes($this->settings->for($terminal));

        return DB::transaction(function () use ($reservation, $tableIds, $terminal, $by, $holdMinutes): TableReservation {
            $locked = Reservations::lockBooked($reservation, $terminal->outlet_id);
            $before = Reservations::tablesOf($locked);
            $all = Seating::lock($terminal->outlet_id, [...$before->modelKeys(), ...$tableIds])->keyBy('id');
            $tables = $all->only($tableIds)->values();

            $seats = (int) $tables->sum('seats');
            if ($seats < $locked->guests) {
                throw ValidationException::withMessages(['table_ids' => sprintf(BookReservation::TOO_SMALL, $seats, $locked->guests)]);
            }
            if (Reservations::clashing($tableIds, CarbonImmutable::instance($locked->reserved_for), $locked->getKey()) !== []) {
                throw ValidationException::withMessages(['table_ids' => Reservations::CLASH]);
            }

            Reservations::release($locked);
            Reservations::hold($locked, $tables, $holdMinutes);
            $after = Reservations::tablesOf($locked);

            activity('tables')->performedOn($locked)->causedBy($by)->event('reservation_tables_changed')
                ->withProperties(['reservation' => $locked->number, 'from' => $before->pluck('code')->all(), 'to' => $after->pluck('code')->all(), 'terminal' => $terminal->code])
                ->log("Reservation {$locked->number} moved to ".Seating::codes($after));
            ReservationsChanged::dispatch($terminal->outlet_id);

            return $locked;
        });
    }
}
