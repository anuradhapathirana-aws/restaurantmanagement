<?php

namespace App\Modules\Menu\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One option: Egg −150, Cheese +250.
 *
 * @property string $modifier_group_id
 * @property string $name
 * @property string $price_delta
 * @property bool $is_default
 * @property int $sort
 * @property bool $is_active
 */
class Modifier extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'price_delta' => 'decimal:2',
            'is_default' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
            'origin' => ChangeOrigin::class,
        ];
    }

    /** @return BelongsTo<ModifierGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }
}
