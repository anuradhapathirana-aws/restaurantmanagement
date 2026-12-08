<?php

namespace App\Modules\Tables\Models;

use App\Core\Models\CoreModel;
use App\Modules\Orders\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which order sat at which table, and when. Merge adds rows to one order; Move table releases
 * one and adds another. History: never deleted.
 *
 * @property string $order_id
 * @property string $dining_table_id
 * @property bool $is_primary
 * @property CarbonInterface $joined_at
 * @property CarbonInterface|null $released_at
 */
class OrderTable extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'joined_at' => 'datetime', 'released_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id')->withTrashed();
    }
}
