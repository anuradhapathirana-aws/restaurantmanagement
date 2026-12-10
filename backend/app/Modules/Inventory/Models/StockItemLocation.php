<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item's settings at one location: par and reorder levels (in the base unit), shelf or bin,
 * and whether the location stocks it at all. Drives low-stock alerts and the reorder list.
 *
 * @property string $stock_item_id
 * @property string $stock_location_id
 * @property string|null $par_level
 * @property string|null $reorder_level
 * @property string|null $reorder_qty
 * @property string|null $bin
 * @property bool $is_stocked
 */
class StockItemLocation extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'par_level' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'reorder_qty' => 'decimal:3',
            'is_stocked' => 'boolean',
        ];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }
}
