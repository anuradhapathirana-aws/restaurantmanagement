<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A group of stock items for reports and counts (Vegetables, Spirits, Amenities), one level of
 * parent at most. Switched off, never deleted.
 *
 * @property string|null $parent_id
 * @property string $name
 * @property int $sort
 * @property bool $is_active
 */
class StockCategory extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<StockCategory, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class, 'parent_id');
    }
}
