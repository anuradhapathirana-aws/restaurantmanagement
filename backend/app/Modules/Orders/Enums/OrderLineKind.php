<?php

namespace App\Modules\Orders\Enums;

/** A buffet cover line follows the guest counters and goes to no station (spec §4). */
enum OrderLineKind: string
{
    case Item = 'item';
    case BuffetCover = 'buffet_cover';
}
