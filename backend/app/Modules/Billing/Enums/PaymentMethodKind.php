<?php

namespace App\Modules\Billing\Enums;

use Filament\Support\Contracts\HasLabel;

/** What kind of payment a method is (schema.dbml `payment_methods.kind`). It decides the payment dialog's right column. */
enum PaymentMethodKind: string implements HasLabel
{
    case Cash = 'cash';
    case Card = 'card';
    case Bank = 'bank';
    case Cheque = 'cheque';
    case Voucher = 'voucher';
    /** Charge to room: shown on the POS once Rooms (F12) lists checked-in guests (F10 D1). */
    case RoomCharge = 'room_charge';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Card => 'Card',
            self::Bank => 'Bank transfer',
            self::Cheque => 'Cheque',
            self::Voucher => 'Voucher',
            self::RoomCharge => 'Charge to room',
        };
    }
}
