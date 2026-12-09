<?php

namespace App\Modules\Billing\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a manager approved (schema.dbml `approvals.action`). F9: discounts and voids; F8: refunding a reservation's advance. */
enum ApprovalAction: string implements HasLabel
{
    case Discount = 'discount';
    case VoidLine = 'void_line';
    case VoidOrder = 'void_order';
    case Refund = 'refund';
    case RefundAdvance = 'refund_advance';
    case CloseShift = 'close_shift';

    public function getLabel(): string
    {
        return match ($this) {
            self::Discount => 'Discount',
            self::VoidLine => 'Void an item',
            self::VoidOrder => 'Void an order',
            self::Refund => 'Refund',
            self::RefundAdvance => 'Refund an advance',
            self::CloseShift => 'Close a shift',
        };
    }

    /** The reason chips the approval dialog offers for this action. */
    public function reasonContext(): ReasonContext
    {
        return match ($this) {
            self::Discount => ReasonContext::Discount,
            self::VoidLine => ReasonContext::VoidLine,
            self::VoidOrder => ReasonContext::VoidOrder,
            self::Refund => ReasonContext::Refund,
            self::RefundAdvance => ReasonContext::ReservationCancel,
            self::CloseShift => ReasonContext::CloseShift,
        };
    }
}
