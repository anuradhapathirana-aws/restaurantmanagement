<?php

namespace App\Modules\Menu\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A menu column button (spec §2.1). Popular is not a category: see MenuItemOutlet::popular_sort.
 *
 * @property string $name
 * @property string|null $code_digit first digit of its dish codes (1 = Sri Lankan)
 * @property string $colour_light
 * @property string $colour_dark
 * @property int $sort
 * @property bool $is_active
 */
class MenuCategory extends BaseModel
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

    /** @return HasMany<MenuItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }
}
