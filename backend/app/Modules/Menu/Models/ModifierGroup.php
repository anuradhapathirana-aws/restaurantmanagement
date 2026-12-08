<?php

namespace App\Modules\Menu\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Models\BaseModel;
use App\Modules\Menu\Enums\ModifierSelection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An option set (Protein, Spice level, Extras…), shared by the dishes it is linked to.
 *
 * @property string $name
 * @property ModifierSelection $selection
 * @property int $min_select
 * @property int|null $max_select
 * @property bool $is_active
 */
class ModifierGroup extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'selection' => ModifierSelection::class,
            'min_select' => 'integer',
            'max_select' => 'integer',
            'sort' => 'integer',
            'is_active' => 'boolean',
            'origin' => ChangeOrigin::class,
        ];
    }

    /** @return HasMany<Modifier, $this> */
    public function modifiers(): HasMany
    {
        return $this->hasMany(Modifier::class)->orderBy('sort');
    }

    /** @return BelongsToMany<MenuItem, $this> */
    public function dishes(): BelongsToMany
    {
        return $this->belongsToMany(MenuItem::class);
    }
}
