<?php

namespace App\Modules\Billing\Enums;

/**
 * A saved split. F10 saves a split with the payment of its first part (D3), so it is locked from
 * the start; active and undone stay for a split saved before any payment.
 */
enum BillSplitStatus: string
{
    case Active = 'active';
    case Locked = 'locked';
    case Undone = 'undone';
}
