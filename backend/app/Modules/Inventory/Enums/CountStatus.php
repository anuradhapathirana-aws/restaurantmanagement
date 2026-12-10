<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * A stock count's state (inventory-plan §5): counting (quantities are typed in) → review (the
 * differences are checked, sorted by value) → posted. Counting or in review, it can be cancelled.
 */
enum CountStatus: string implements HasColor, HasIcon, HasLabel
{
    case Counting = 'counting';
    case Review = 'review';
    case Posted = 'posted';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Counting => 'Counting',
            self::Review => 'In review',
            self::Posted => 'Posted',
            self::Cancelled => 'Cancelled',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Counting => 'warning',
            self::Review => 'info',
            self::Posted => 'success',
            self::Cancelled => 'gray',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Counting => Heroicon::OutlinedPencil,
            self::Review => Heroicon::OutlinedMagnifyingGlass,
            self::Posted => Heroicon::OutlinedCheckBadge,
            self::Cancelled => Heroicon::OutlinedXCircle,
        };
    }
}
