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
    /** Joined into another table's order (F6 Merge tables); its lines moved there. */
    case Merged = 'merged';
    /** Closed with nothing on it: a table seated and released (F6). */
    case Closed = 'closed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Open => 'Open',
            self::BillPrinted => 'Bill printed',
            self::Paid => 'Paid',
            self::Voided => 'Voided',
            self::Merged => 'Merged',
            self::Closed => 'Closed',
        };
    }
}
