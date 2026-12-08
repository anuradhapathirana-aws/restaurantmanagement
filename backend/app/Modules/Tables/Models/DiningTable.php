<?php

namespace App\Modules\Tables\Models;

use App\Core\Models\BaseModel;
use App\Core\Models\Outlet;
use App\Modules\Tables\Enums\TableShape;
use App\Modules\Tables\Enums\TableStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A table on the floor plan (T1, P5, B2). Its row is the one locked when it is seated, merged,
 * moved or released.
 *
 * @property string $outlet_id
 * @property string $floor_section_id
 * @property string $code
 * @property int $seats
 * @property TableShape $shape
 * @property TableStatus $status
 * @property int $sort
 * @property bool $is_active
 * @property-read OrderTable|null $current
 */
class DiningTable extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'seats' => 'integer',
            'shape' => TableShape::class,
            'status' => TableStatus::class,
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<FloorSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(FloorSection::class, 'floor_section_id')->withTrashed();
    }

    /** The order sitting here now, if any. @return HasOne<OrderTable, $this> */
    public function current(): HasOne
    {
        return $this->hasOne(OrderTable::class)->whereNull('released_at');
    }
}
