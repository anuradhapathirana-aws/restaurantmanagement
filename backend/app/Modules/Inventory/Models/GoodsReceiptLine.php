<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Modules\Menu\Models\TaxRate;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One item on a GRN: qty in the chosen pack (or the base unit), its price per pack before tax,
 * the tax on it and the line total before tax. base_qty = qty × the pack's factor; it is what the
 * ledger receives. The source of the line's `purchase` movement.
 *
 * @property string $goods_receipt_id
 * @property string|null $purchase_order_line_id
 * @property string $stock_item_id
 * @property string|null $stock_item_unit_id
 * @property string $qty
 * @property string $base_qty
 * @property string $unit_price
 * @property string|null $tax_rate_id
 * @property string $tax_amount
 * @property string $line_total
 * @property string|null $batch_no
 * @property Carbon|null $expiry_date
 * @property-read StockItem $stockItem
 * @property-read StockItemUnit|null $pack
 */
class GoodsReceiptLine extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'base_qty' => 'decimal:3',
            'unit_price' => 'decimal:4',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'expiry_date' => 'date',
        ];
    }

    /** @return BelongsTo<GoodsReceipt, $this> */
    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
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

    /** @return BelongsTo<TaxRate, $this> */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class)->withTrashed();
    }
}
