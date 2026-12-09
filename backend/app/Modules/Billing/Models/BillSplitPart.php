<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One guest's share of a split bill ("Guest 2"), with its share of each total. Rounding leftovers
 * go to the last part.
 *
 * @property string $bill_split_id
 * @property int $part_no 1…8
 * @property string $subtotal
 * @property string $discount_amount
 * @property string $service_amount
 * @property string $tax_amount
 * @property string $total
 * @property CarbonInterface|null $paid_at
 */
class BillSplitPart extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'part_no' => 'integer',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'service_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function label(): string
    {
        return "Guest {$this->part_no}";
    }

    /** @return BelongsTo<BillSplit, $this> */
    public function split(): BelongsTo
    {
        return $this->belongsTo(BillSplit::class, 'bill_split_id');
    }

    /** @return HasMany<BillSplitPartLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BillSplitPartLine::class);
    }
}
