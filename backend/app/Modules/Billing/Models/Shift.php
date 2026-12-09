<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\BaseModel;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\ShiftStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cash drawer shift on one terminal (the restaurant till POS-01, the front desk FD-01).
 * F1 opens it with the opening float; F11 counts the cash and closes it.
 *
 * @property ShiftStatus $status
 * @property string $opening_float
 * @property string $outlet_id
 * @property string $terminal_id
 * @property CarbonInterface $opened_at
 * @property-read Terminal $terminal
 * @property-read User $openedBy
 */
class Shift extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ShiftStatus::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_float' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    /**
     * @param  Builder<Shift>  $query
     * @return Builder<Shift>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', ShiftStatus::Open);
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return HasMany<ShiftCashCount, $this> */
    public function cashCounts(): HasMany
    {
        return $this->hasMany(ShiftCashCount::class);
    }

    /** @return HasMany<ShiftReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(ShiftReport::class);
    }
}
