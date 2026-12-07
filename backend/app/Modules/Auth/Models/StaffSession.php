<?php

namespace App\Modules\Auth\Models;

use App\Core\Models\BaseModel;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Auth\StaffSessionEnd;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One PIN sign-in on one terminal (decision D2). It ends on Lock, on the next sign-in
 * on that terminal, when the person is switched off, or after pos.auth.session_max_hours.
 *
 * @property StaffSessionEnd|null $end_reason
 */
class StaffSession extends BaseModel
{
    protected $hidden = ['token_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'last_used_at' => 'datetime',
            'ended_at' => 'datetime',
            'resumed_offline_at' => 'datetime',
            'end_reason' => StaffSessionEnd::class,
        ];
    }

    /**
     * @param  Builder<StaffSession>  $query
     * @return Builder<StaffSession>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    public function hasExpired(): bool
    {
        return $this->started_at->lt(now()->subHours((int) config('pos.auth.session_max_hours')));
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
