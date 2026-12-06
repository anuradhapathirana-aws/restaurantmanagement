<?php

namespace App\Core\Models;

use App\Core\Enums\ChangeOrigin;
use App\Core\Enums\ScheduledChangeStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A menu or settings change with an "Apply from" time. Applied by ApplyScheduledChanges.
 * target_type 'setting': payload = {group, key, scope, scope_ref, value}.
 */
class ScheduledChange extends CoreModel
{
    public const TARGET_SETTING = 'setting';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'apply_at' => 'datetime',
            'applied_at' => 'datetime',
            'status' => ScheduledChangeStatus::class,
            'origin' => ChangeOrigin::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
