<?php

namespace App\Core\Models;

use App\Core\Enums\OrderType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Which order-type tabs an outlet shows, and the service charge rate of each. */
class OutletOrderType extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_type' => OrderType::class,
            'is_enabled' => 'boolean',
            'service_charge_rate' => 'decimal:2',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
