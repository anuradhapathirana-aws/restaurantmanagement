<?php

namespace App\Modules\Billing\Enums;

/** How a bill is split (spec §10): equal shares, or each guest's own items. */
enum BillSplitMode: string
{
    case Equal = 'equal';
    case ByItem = 'by_item';
}
