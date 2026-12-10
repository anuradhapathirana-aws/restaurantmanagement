<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A pack a stock item is bought, counted or scanned in ("Case 12" = 12 pcs), with its own barcode.
 * Removed outright with the item's form; documents keep their base quantities.
 *
 * @property string $stock_item_id
 * @property string $label
 * @property string $factor_to_base
 * @property string|null $barcode
 * @property bool $is_purchase_default
 * @property bool $is_count_default
 */
class StockItemUnit extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'factor_to_base' => 'decimal:3',
            'is_purchase_default' => 'boolean',
            'is_count_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }
}
