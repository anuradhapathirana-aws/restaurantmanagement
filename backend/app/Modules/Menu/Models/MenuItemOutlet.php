<?php

namespace App\Modules\Menu\Models;

use App\Core\Models\CoreModel;
use App\Core\Models\Outlet;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where a dish is sold, which station makes it there, whether it is sold out (F20), and its
 * place in Popular (null = not in Popular). Not soft-deleted: a row is removed when the dish
 * stops being sold at the outlet.
 *
 * @property string $menu_item_id
 * @property string $outlet_id
 * @property string|null $station_id null = no ticket (buffet covers, counter items)
 * @property bool $is_available
 * @property int|null $popular_sort
 */
class MenuItemOutlet extends CoreModel
{
    protected $table = 'menu_item_outlet';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'popular_sort' => 'integer',
        ];
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Station, $this> */
    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }
}
