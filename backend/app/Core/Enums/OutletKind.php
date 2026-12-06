<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** A selling point inside one hotel. */
enum OutletKind: string implements HasLabel
{
    case Restaurant = 'restaurant';
    case Bar = 'bar';
    case RoomService = 'room_service';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Restaurant => 'Restaurant',
            self::Bar => 'Bar',
            self::RoomService => 'Room service',
            self::Other => 'Other',
        };
    }
}
