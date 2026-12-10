<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Modules\Inventory\Enums\UnitDimension;

/**
 * A unit of measure (g, kg, ml, l, pcs). Each dimension has one base unit (g, ml, pcs) that stock
 * is kept in; the others convert to it by factor_to_base (kg = 1000 g). Seeded; the admin may add
 * more (a tot = 25 ml). Never deleted: recipes and items point at it.
 *
 * @property string $code
 * @property string $name
 * @property UnitDimension $dimension
 * @property string $factor_to_base
 * @property bool $is_base
 */
class Unit extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dimension' => UnitDimension::class,
            'factor_to_base' => 'decimal:6',
            'is_base' => 'boolean',
        ];
    }
}
