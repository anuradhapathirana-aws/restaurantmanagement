<?php

namespace App\Modules\Billing\Enums;

/**
 * An advance (deposit) taken for a table reservation, later a room booking (schema.dbml
 * `advances.status`): held until it is used on the bill, refunded or kept.
 */
enum AdvanceStatus: string
{
    case Held = 'held';
    case Used = 'used';
    case Refunded = 'refunded';
    case Kept = 'kept';
}
