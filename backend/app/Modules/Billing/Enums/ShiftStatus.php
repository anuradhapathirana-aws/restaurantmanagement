<?php

namespace App\Modules\Billing\Enums;

enum ShiftStatus: string
{
    case Open = 'open';
    case Closed = 'closed';
}
