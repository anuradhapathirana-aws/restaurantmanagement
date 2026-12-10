<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Models\User;
use App\Modules\Billing\Models\Approval;
use App\Modules\Inventory\Enums\AdjustmentType;
use App\Modules\Inventory\Enums\StockDocStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A stock adjustment at one location (inventory-plan §5): opening stock, waste, staff meal,
 * damage, correction or a department issue. Posting writes one movement per line. Never
 * deleted: a draft is cancelled, a posted one stays.
 *
 * @property string $number
 * @property string $stock_location_id
 * @property AdjustmentType $type
 * @property string|null $department_id
 * @property StockDocStatus $status
 * @property string|null $note
 * @property string|null $approval_id
 * @property string $created_by
 * @property string|null $posted_by
 * @property Carbon|null $posted_at
 * @property-read StockLocation $location
 * @property-read Department|null $department
 */
class StockAdjustment extends CoreModel
{
    protected $attributes = ['status' => 'draft'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => AdjustmentType::class,
            'status' => StockDocStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withTrashed();
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    /** @return HasMany<StockAdjustmentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class);
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
