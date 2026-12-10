<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * What one sale of something uses (inventory-plan §4). F14 makes only the hidden one-line recipe
 * of a bought-in item (Track stock: 1 pcs of its stock item); F15 adds dish, option and prep
 * recipes. One active version per owner; a change makes a new version and the old one stays for
 * audit, so recipes are never deleted.
 *
 * @property string|null $updated_by
 * @property string $recipeable_type
 * @property string $recipeable_id
 * @property int $version
 * @property string $yield_qty
 * @property string|null $yield_unit_id
 * @property bool $is_active
 * @property string|null $note
 * @property-read Collection<int, RecipeLine> $lines
 */
class Recipe extends CoreModel
{
    protected $attributes = ['version' => 1, 'yield_qty' => '1.000', 'is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'yield_qty' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function recipeable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<RecipeLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RecipeLine::class)->orderBy('sort');
    }
}
