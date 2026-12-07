<?php

namespace App\Modules\Orders\Enums;

use Filament\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Open = 'open';
    case BillPrinted = 'bill_printed';
    case Paid = 'paid';
    case Voided = 'voided';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Open => 'Open',
            self::BillPrinted => 'Bill printed',
            self::Paid => 'Paid',
            self::Voided => 'Voided',
        };
    }
}
