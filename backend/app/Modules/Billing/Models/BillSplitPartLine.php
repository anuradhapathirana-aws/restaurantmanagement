<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;

/**
 * An order line given to one guest of a split by item.
 *
 * @property string $bill_split_part_id
 * @property string $order_line_id
 * @property int $quantity
 */
class BillSplitPartLine extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }
}
