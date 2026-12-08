<?php

namespace App\Modules\Menu\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Models\BaseModel;
use App\Core\Models\Outlet;
use App\Modules\Menu\Enums\GuestKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A buffet session of an outlet (spec §4: Lunch 12:00 to 15:30, Dinner 19:00 to 22:30). Its
 * adult and child cover dishes carry the prices. Switched off, never deleted.
 *
 * @property string $outlet_id
 * @property string $name
 * @property string $starts_at "12:00:00"
 * @property string $ends_at
 * @property int $sort
 * @property bool $is_active
 */
class BuffetSession extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_active' => 'boolean',
            'origin' => ChangeOrigin::class,
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return HasMany<BuffetSessionRate, $this> */
    public function rates(): HasMany
    {
        return $this->hasMany(BuffetSessionRate::class);
    }

    /** The cover dish for this kind of guest. */
    public function coverItemId(GuestKind $kind): ?string
    {
        return $this->rates->firstWhere('guest_kind', $kind)?->menu_item_id;
    }

    /** "12:00 to 15:30" (the chip's tooltip). */
    public function hours(): string
    {
        return substr($this->starts_at, 0, 5).' to '.substr($this->ends_at, 0, 5);
    }

    /** @param Builder<BuffetSession> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
