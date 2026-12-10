<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\BaseModel;
use App\Core\Models\Outlet;
use App\Modules\Inventory\Enums\StockLocationKind;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where stock physically sits: MAIN-STORE, KITCHEN, BAR, POOL-BAR, MINIBAR (inventory-plan §3).
 * An outlet's location belongs to it; the main store is central (no outlet). Switched off, never deleted.
 *
 * @property string $code
 * @property string $name
 * @property StockLocationKind $kind
 * @property string|null $outlet_id
 * @property bool $is_active
 */
class StockLocation extends BaseModel
{
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => StockLocationKind::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
