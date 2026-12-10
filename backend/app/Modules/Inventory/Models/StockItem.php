<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\BaseModel;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Menu\Models\TaxRate;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Anything the hotel keeps stock of (inventory-plan §3), kept in one base unit (g, ml or pcs).
 * avg_cost is the weighted average cost per base unit across all locations; it changes only when
 * stock comes in at a cost (StockLedger). Switched off, never deleted.
 *
 * @property string|null $updated_by
 * @property string $code
 * @property string $name
 * @property string $stock_category_id
 * @property StockItemKind $kind
 * @property string $base_unit_id
 * @property string|null $barcode
 * @property bool $track_batches
 * @property int|null $shelf_life_days
 * @property string $avg_cost
 * @property string $last_cost
 * @property string|null $purchase_tax_rate_id
 * @property bool $is_active
 * @property-read StockCategory $category
 * @property-read Unit $baseUnit
 */
class StockItem extends BaseModel
{
    /** Same defaults as the migration, so a new model is right before it is reloaded. */
    protected $attributes = ['avg_cost' => '0.0000', 'last_cost' => '0.0000', 'is_active' => true, 'track_batches' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => StockItemKind::class,
            'track_batches' => 'boolean',
            'shelf_life_days' => 'integer',
            'avg_cost' => 'decimal:4',
            'last_cost' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<StockCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class, 'stock_category_id');
    }

    /** @return BelongsTo<Unit, $this> */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    /** @return BelongsTo<TaxRate, $this> */
    public function purchaseTaxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class, 'purchase_tax_rate_id');
    }

    /** @return HasMany<StockItemUnit, $this> */
    public function packs(): HasMany
    {
        return $this->hasMany(StockItemUnit::class);
    }

    /** @return HasMany<StockItemLocation, $this> */
    public function locationSettings(): HasMany
    {
        return $this->hasMany(StockItemLocation::class);
    }

    /** @return HasMany<StockLevel, $this> */
    public function levels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
