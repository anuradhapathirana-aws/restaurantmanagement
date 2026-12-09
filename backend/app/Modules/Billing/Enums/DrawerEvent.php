<?php

namespace App\Modules\Billing\Enums;

/** Why a cash drawer opened outside a payment (schema.dbml `cash_drawer_events.kind`). F11 logs no-sales; paid in / out are planned. */
enum DrawerEvent: string
{
    case NoSale = 'no_sale';
    case PaidIn = 'paid_in';
    case PaidOut = 'paid_out';
}
