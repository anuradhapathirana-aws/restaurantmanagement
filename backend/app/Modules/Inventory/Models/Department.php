<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\BaseModel;

/**
 * A cost centre that receives a department issue (Housekeeping, Front office, Staff meals,
 * Maintenance). Switched off, never deleted.
 *
 * @property string $code
 * @property string $name
 * @property bool $is_active
 */
class Department extends BaseModel
{
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
