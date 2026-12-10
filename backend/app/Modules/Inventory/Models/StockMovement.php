<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One row of the append-only stock ledger (inventory-plan §2): a signed quantity in the item's base
 * unit, at the cost of the moment. Never updated or deleted; a mistake is fixed with a reversing
 * movement. Written only by StockLedger.
 *
 * @property string $stock_item_id
 * @property string $stock_location_id
 * @property string|null $stock_batch_id
 * @property StockMovementType $type
 * @property string $quantity
 * @property string $unit_cost
 * @property string $total_cost
 * @property string $source_type
 * @property string $source_id
 * @property string|null $department_id
 * @property Carbon $business_date
 * @property Carbon $occurred_at
 * @property string|null $created_by
 * @property Carbon|null $created_at
 */
class StockMovement extends CoreModel
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:2',
            'business_date' => 'date',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw new LogicException('Stock movements are append-only: post a reversing movement instead.'));
        static::deleting(fn (): never => throw new LogicException('Stock movements are append-only: post a reversing movement instead.'));
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class);
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id');
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
