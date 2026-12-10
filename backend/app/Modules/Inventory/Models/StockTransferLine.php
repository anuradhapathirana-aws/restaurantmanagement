<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item on a transfer, in the chosen pack (or the base unit): asked for, sent, received.
 * The source of the line's transfer_out, transfer_in and transfer_variance movements.
 *
 * @property string $stock_transfer_id
 * @property string $stock_item_id
 * @property string|null $stock_item_unit_id
 * @property string|null $qty_requested
 * @property string|null $qty_sent
 * @property string|null $qty_received
 * @property-read StockItem $stockItem
 * @property-read StockItemUnit|null $pack
 */
class StockTransferLine extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'qty_requested' => 'decimal:3',
            'qty_sent' => 'decimal:3',
            'qty_received' => 'decimal:3',
        ];
    }

    /** @return BelongsTo<StockTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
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
