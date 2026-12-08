<?php

namespace App\Modules\Tables\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** What the floor plan stores; Reserved is worked out from reservations (F8). */
enum TableStatus: string implements HasColor, HasIcon, HasLabel
{
    case Free = 'free';
    case Occupied = 'occupied';
    case BillPrinted = 'bill_printed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Free => 'Free',
            self::Occupied => 'Occupied',
            self::BillPrinted => 'Bill printed',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Free => 'success',
            self::Occupied => 'primary',
            self::BillPrinted => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Free => Heroicon::OutlinedCheckCircle,
            self::Occupied => Heroicon::OutlinedUsers,
            self::BillPrinted => Heroicon::OutlinedReceiptPercent,
        };
    }
}
