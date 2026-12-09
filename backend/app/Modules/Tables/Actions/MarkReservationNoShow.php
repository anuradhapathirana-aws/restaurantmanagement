<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Actions\SettleAdvance;
use App\Modules\Billing\Enums\AdvanceStatus;
use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Shifts;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Support\Reservations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * No-show (spec §8, prototype res-noshow): today's booking only. The advance is kept and the
 * tables are free: "RS-0012 marked as no-show. The advance of LKR 5,000 is kept and the table is free."
 */
final class MarkReservationNoShow
{
    public const NOT_TODAY = 'Only today\'s bookings can be marked as no-show.';

    public function __construct(
        private readonly SettleAdvance $settle,
        private readonly Shifts $shifts,
    ) {}

    /** @throws ValidationException */
    public function handle(TableReservation $reservation, Terminal $terminal, User $by): TableReservation
    {
        return DB::transaction(function () use ($reservation, $terminal, $by): TableReservation {
            $locked = Reservations::lockBooked($reservation, $terminal->outlet_id);
            if (! CarbonImmutable::instance($locked->reserved_for)->timezone((string) config('app.timezone'))->isToday()) {
                throw ValidationException::withMessages(['reservation' => self::NOT_TODAY]);
            }

            $advance = Advance::query()->whereMorphedTo('advanceable', $locked)->where('status', AdvanceStatus::Held)->lockForUpdate()->first();
            if ($advance !== null) {
                $this->settle->handle($advance, AdvanceStatus::Kept, $this->shifts->openOn($terminal)?->getKey(), $by);
            }
            Reservations::release($locked);
            $locked->forceFill(['status' => ReservationStatus::NoShow, 'closed_by' => $by->getKey(), 'closed_at' => now()])->save();

            activity('tables')->performedOn($locked)->causedBy($by)->event('reservation_no_show')
                ->withProperties(['reservation' => $locked->number, 'advance' => $advance?->number, 'kept' => $advance?->amount, 'terminal' => $terminal->code])
                ->log("Reservation {$locked->number} marked as no-show, advance kept");
            ReservationsChanged::dispatch($terminal->outlet_id);

            return $locked;
        });
    }
}
