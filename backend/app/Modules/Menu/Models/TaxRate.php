<?php

namespace App\Modules\Menu\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Models\BaseModel;

/**
 * @property string $name
 * @property string $rate
 * @property bool $is_default
 * @property bool $is_active
 */
class TaxRate extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'origin' => ChangeOrigin::class,
        ];
    }
}
