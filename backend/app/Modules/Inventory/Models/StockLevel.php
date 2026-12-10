<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The cached balance of one item at one location: the sum of its stock movements. Written only by
 * StockLedger, in the same transaction as the movement, under lockForUpdate. May go negative
 * (inventory.allow_negative_stock). `inventory:check-levels` compares it with the ledger.
 *
 * @property string $stock_item_id
 * @property string $stock_location_id
 * @property string $on_hand
 * @property Carbon|null $last_movement_at
 */
class StockLevel extends CoreModel
{
    protected $attributes = ['on_hand' => '0.000'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'on_hand' => 'decimal:3',
            'last_movement_at' => 'datetime',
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
