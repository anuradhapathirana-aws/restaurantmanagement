<?php

namespace App\Modules\Orders\Enums;

/** An order discount: a percent of what is left, or a fixed amount (never more than what is left). */
enum DiscountType: string
{
    case Percent = 'percent';
    case Amount = 'amount';
}
