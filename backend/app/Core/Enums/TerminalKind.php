<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** desk = the front desk (reception, FD-01) with its own cash drawer, shift and cash-up. */
enum TerminalKind: string implements HasLabel
{
    case Pos = 'pos';
    case Desk = 'desk';
    case Waiter = 'waiter';
    case Kds = 'kds';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pos => 'POS',
            self::Desk => 'Front desk',
            self::Waiter => 'Waiter tablet',
            self::Kds => 'Kitchen or bar screen',
        };
    }
}
