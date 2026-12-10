<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item on a stock count, in its base unit: what the ledger said at the snapshot, what was
 * counted, and the difference (counted − expected) with its value at the average cost.
 * The source of the line's `count_variance` movement.
 *
 * @property string $stock_count_id
 * @property string $stock_item_id
 * @property string $expected_qty
 * @property string|null $counted_qty
 * @property string|null $variance_qty
 * @property string|null $variance_cost
 * @property string|null $counted_by
 * @property-read StockItem $stockItem
 */
class StockCountLine extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expected_qty' => 'decimal:3',
            'counted_qty' => 'decimal:3',
            'variance_qty' => 'decimal:3',
            'variance_cost' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<StockCount, $this> */
    public function stockCount(): BelongsTo
    {
        return $this->belongsTo(StockCount::class);
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }
}
