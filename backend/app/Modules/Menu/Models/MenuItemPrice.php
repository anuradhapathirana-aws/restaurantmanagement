<?php

namespace App\Modules\Menu\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Enums\OrderType;
use App\Core\Models\CoreModel;
use App\Core\Models\Outlet;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An optional price override. The most specific match wins:
 * (outlet + order type) → (order type) → (outlet) → menu_items.base_price.
 *
 * @property string $menu_item_id
 * @property string|null $outlet_id
 * @property OrderType|null $order_type
 * @property string $price
 */
class MenuItemPrice extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_type' => OrderType::class,
            'price' => 'decimal:2',
            'origin' => ChangeOrigin::class,
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
