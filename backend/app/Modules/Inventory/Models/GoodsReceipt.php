<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Models\User;
use App\Modules\Inventory\Enums\StockDocStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A GRN (goods received note, inventory-plan §5): what a supplier delivered to one location,
 * with or without a PO (F16). Posting writes `purchase` movements at the line cost and updates
 * the average cost. Never deleted: a draft is cancelled, a posted one stays.
 *
 * @property string $number
 * @property string $supplier_id
 * @property string|null $purchase_order_id
 * @property string $stock_location_id
 * @property string|null $supplier_invoice_no
 * @property Carbon|null $invoice_date
 * @property StockDocStatus $status
 * @property string $subtotal
 * @property string $tax_amount
 * @property string $total
 * @property string|null $note
 * @property string $created_by
 * @property string|null $posted_by
 * @property Carbon|null $posted_at
 * @property-read Supplier $supplier
 * @property-read StockLocation $location
 */
class GoodsReceipt extends CoreModel
{
    protected $attributes = ['status' => 'draft', 'subtotal' => '0.00', 'tax_amount' => '0.00', 'total' => '0.00'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => StockDocStatus::class,
            'invoice_date' => 'date',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'posted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withTrashed();
    }

    /** @return HasMany<GoodsReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
