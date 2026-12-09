<?php

namespace App\Modules\Tables\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * A table reservation's state (architecture-plan §3.2): booked → seated → completed when the bill
 * is paid; or cancelled / no-show. A seated booking whose order is voided or released goes back to
 * booked with its advance.
 */
enum ReservationStatus: string implements HasLabel
{
    case Booked = 'booked';
    case Seated = 'seated';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function getLabel(): string
    {
        return match ($this) {
            self::Booked => 'Reserved',
            self::Seated => 'Seated',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
        };
    }
}
