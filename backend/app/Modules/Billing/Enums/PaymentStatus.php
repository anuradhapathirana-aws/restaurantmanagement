<?php

namespace App\Modules\Billing\Enums;

/** A payment row; reversed comes with refunds (F19). */
enum PaymentStatus: string
{
    case Completed = 'completed';
    case Reversed = 'reversed';
}
