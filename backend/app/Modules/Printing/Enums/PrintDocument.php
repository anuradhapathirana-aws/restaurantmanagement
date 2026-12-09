<?php

namespace App\Modules\Printing\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a print job prints. Bills, receipts and the drawer pulse come with F10; advance receipts and reports with F8 and F11. */
enum PrintDocument: string implements HasLabel
{
    case Kot = 'kot';
    case Void = 'void';
    case Bill = 'bill';
    case Receipt = 'receipt';
    case AdvanceReceipt = 'advance_receipt';
    case XReport = 'x_report';
    case ZReport = 'z_report';
    /** The cash drawer's pulse, sent through the receipt printer after a cash payment (F10). */
    case Drawer = 'drawer';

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
            self::Drawer => 'Open the cash drawer',
        };
    }
}
