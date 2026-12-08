<?php

namespace App\Modules\Billing\Enums;

use Filament\Support\Contracts\HasLabel;

/** Which dialog a reason chip belongs to (schema.dbml `reasons.context`). F9 uses the first three. */
enum ReasonContext: string implements HasLabel
{
    case Discount = 'discount';
    case VoidLine = 'void_line';
    case VoidOrder = 'void_order';
    case Refund = 'refund';
    case CloseShift = 'close_shift';
    case ReservationCancel = 'reservation_cancel';

    public function getLabel(): string
    {
        return match ($this) {
            self::Discount => 'Discount',
            self::VoidLine => 'Void an item',
            self::VoidOrder => 'Void an order',
            self::Refund => 'Refund',
            self::CloseShift => 'Close a shift',
            self::ReservationCancel => 'Cancel a reservation',
        };
    }
}
