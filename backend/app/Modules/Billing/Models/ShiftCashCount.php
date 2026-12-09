<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;

/**
 * One denomination of a closed shift's drawer count (spec §11, database-plan §5.2): 3 × 5,000.
 * Written once by CloseShift; never changed.
 *
 * @property string $shift_id
 * @property string $denomination
 * @property int $quantity
 * @property string $amount
 */
class ShiftCashCount extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['denomination' => 'decimal:2', 'quantity' => 'integer', 'amount' => 'decimal:2'];
    }
}
