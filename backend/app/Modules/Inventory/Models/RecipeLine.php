<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stock item a recipe uses: the quantity in a unit of the item's dimension, plus the waste
 * percent (10 = 110% is taken). Kept with its recipe version, never deleted.
 *
 * @property string $recipe_id
 * @property string $stock_item_id
 * @property string $quantity
 * @property string $unit_id
 * @property string $waste_percent
 * @property int $sort
 * @property-read StockItem $stockItem
 * @property-read Unit $unit
 */
class RecipeLine extends CoreModel
{
    protected $attributes = ['waste_percent' => '0.00', 'sort' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'waste_percent' => 'decimal:2',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Recipe, $this> */
    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class);
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
