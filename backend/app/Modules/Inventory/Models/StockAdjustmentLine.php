<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item on an adjustment. qty is signed and in the chosen pack (or the base unit): waste,
 * staff meal, damage and department issue are negative. unit_cost (per pack) is entered only for
 * opening stock and a correction that adds; everything else moves at the average cost, which is
 * written here when the adjustment is posted. The source of the line's movement.
 *
 * @property string $stock_adjustment_id
 * @property string $stock_item_id
 * @property string|null $stock_item_unit_id
 * @property string $qty
 * @property string|null $unit_cost
 * @property string|null $reason_id
 * @property-read StockItem $stockItem
 * @property-read StockItemUnit|null $pack
 */
class StockAdjustmentLine extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'unit_cost' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<StockAdjustment, $this> */
    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class, 'stock_adjustment_id');
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    /** @return BelongsTo<StockItemUnit, $this> */
    public function pack(): BelongsTo
    {
        return $this->belongsTo(StockItemUnit::class, 'stock_item_unit_id');
    }
}
