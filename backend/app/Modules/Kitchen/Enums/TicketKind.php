<?php

namespace App\Modules\Kitchen\Enums;

/** An order ticket (Send) or a void ticket (F9: "*** VOID ***"). */
enum TicketKind: string
{
    case Order = 'order';
    case Void = 'void';
}
