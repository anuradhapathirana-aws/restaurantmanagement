<?php

namespace App\Modules\Inventory\Models;

use App\Core\Models\CoreModel;
use App\Models\User;
use App\Modules\Billing\Models\Approval;
use App\Modules\Inventory\Enums\CountScope;
use App\Modules\Inventory\Enums\CountStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A stock count at one location (inventory-plan §5). Each line's expected quantity is frozen at
 * snapshot_at, so what is sold while people count doesn't change the difference: posting writes
 * counted − expected as a `count_variance` movement. Never deleted: it is cancelled.
 *
 * @property string $number
 * @property string $stock_location_id
 * @property CountScope $scope
 * @property string|null $stock_category_id
 * @property bool $blind
 * @property CountStatus $status
 * @property Carbon $snapshot_at
 * @property string|null $approval_id
 * @property string $created_by
 * @property string|null $posted_by
 * @property Carbon|null $posted_at
 * @property-read StockLocation $location
 * @property-read StockCategory|null $category
 */
class StockCount extends CoreModel
{
    protected $attributes = ['status' => 'counting', 'blind' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'scope' => CountScope::class,
            'status' => CountStatus::class,
            'blind' => 'boolean',
            'snapshot_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'stock_location_id')->withTrashed();
    }

    /** @return BelongsTo<StockCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(StockCategory::class, 'stock_category_id')->withTrashed();
    }

    /** @return HasMany<StockCountLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }

    /**
     * The lines for review: the biggest difference in value first.
     *
     * @return HasMany<StockCountLine, $this>
     */
    public function reviewLines(): HasMany
    {
        return $this->hasMany(StockCountLine::class)->with('stockItem.baseUnit')->orderByRaw('ABS(COALESCE(variance_cost, 0)) DESC')->orderBy('id');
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
