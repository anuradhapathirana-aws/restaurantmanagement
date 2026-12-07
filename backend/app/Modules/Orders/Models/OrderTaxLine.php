<?php

namespace App\Modules\Orders\Models;

use App\Core\Models\CoreModel;

/**
 * The tax for one rate on one order, rebuilt by RecalculateOrder (printed on the receipt).
 *
 * @property string $tax_rate_id
 * @property string $rate
 * @property string $taxable_amount
 * @property string $tax_amount
 */
class OrderTaxLine extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'taxable_amount' => 'decimal:2', 'tax_amount' => 'decimal:2'];
    }
}
