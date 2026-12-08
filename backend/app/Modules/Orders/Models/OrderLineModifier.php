<?php

namespace App\Modules\Orders\Models;

use App\Core\Models\CoreModel;

/**
 * An option chosen on a line, copied at the time of sale.
 *
 * @property string $order_line_id
 * @property string $modifier_id
 * @property string $group_name
 * @property string $name
 * @property string $price_delta
 */
class OrderLineModifier extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['price_delta' => 'decimal:2', 'position' => 'integer'];
    }
}
