<?php

namespace App\Modules\Kitchen\Enums;

use Filament\Support\Contracts\HasLabel;

/** new → preparing → ready → served; a void ticket goes new → acknowledged (spec §5). */
enum TicketStatus: string implements HasLabel
{
    case New = 'new';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Acknowledged = 'acknowledged';

    public function getLabel(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready to serve',
            self::Served => 'Served',
            self::Acknowledged => 'Acknowledged',
        };
    }

    /** Still on the kitchen or bar display. */
    public function isOpen(): bool
    {
        return in_array($this, [self::New, self::Preparing, self::Ready], true);
    }
}
