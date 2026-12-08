<?php

namespace App\Modules\Printing\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a print job prints. Bills, receipts and reports come with F8, F10 and F11. */
enum PrintDocument: string implements HasLabel
{
    case Kot = 'kot';
    case Void = 'void';
    case Bill = 'bill';
    case Receipt = 'receipt';
    case AdvanceReceipt = 'advance_receipt';
    case XReport = 'x_report';
    case ZReport = 'z_report';

    public function getLabel(): string
    {
        return match ($this) {
            self::Kot => 'Kitchen or bar ticket',
            self::Void => 'Void ticket',
            self::Bill => 'Bill',
            self::Receipt => 'Receipt',
            self::AdvanceReceipt => 'Advance receipt',
            self::XReport => 'X report',
            self::ZReport => 'Z report',
        };
    }
}
