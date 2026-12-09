<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use App\Modules\Billing\Enums\BillSplitMode;
use App\Modules\Billing\Enums\BillSplitStatus;
use App\Modules\Orders\Models\Order;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A bill split between guests (spec §10), saved with its first part's payment (F10 D3) and
 * locked from then on: no item, discount or void change until every part is paid.
 *
 * @property string $order_id
 * @property BillSplitMode $mode
 * @property int $parts
 * @property BillSplitStatus $status
 * @property string $created_by
 */
class BillSplit extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mode' => BillSplitMode::class,
            'status' => BillSplitStatus::class,
            'parts' => 'integer',
            'undone_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<BillSplitPart, $this> */
    public function splitParts(): HasMany
    {
        return $this->hasMany(BillSplitPart::class)->orderBy('part_no');
    }
}
