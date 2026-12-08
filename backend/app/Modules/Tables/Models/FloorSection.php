<?php

namespace App\Modules\Tables\Models;

use App\Core\Models\BaseModel;
use App\Core\Models\Outlet;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A part of the floor: Indoor, Terrace, Bar counter.
 *
 * @property string $outlet_id
 * @property string $name
 * @property int $sort
 * @property bool $is_active
 */
class FloorSection extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['sort' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return HasMany<DiningTable, $this> */
    public function tables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }
}
