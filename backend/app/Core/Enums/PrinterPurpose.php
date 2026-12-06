<?php

namespace App\Core\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a printer is used for. */
enum PrinterPurpose: string implements HasLabel
{
    case Ticket = 'ticket';
    case Receipt = 'receipt';
    case Report = 'report';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ticket => 'Kitchen and bar tickets',
            self::Receipt => 'Bills and receipts',
            self::Report => 'Reports',
        };
    }
}
