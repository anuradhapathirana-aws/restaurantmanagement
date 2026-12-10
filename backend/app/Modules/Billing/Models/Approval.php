<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A manager's decision (spec §9): what, for which order or line, how much, why, who asked and
 * who approved. Append-only (database-plan rule 7): written once, never updated or deleted.
 *
 * @property ApprovalAction $action
 * @property string $approvable_type 'order', 'order_line' or 'advance' (F8)
 * @property string $approvable_id the terminal-made id (the row may not be on the server yet)
 * @property string|null $reason_id
 * @property string|null $reason_text
 * @property string|null $amount what it is worth: the voided amount
 * @property array<string, mixed>|null $details a discount's {type, value}
 * @property string $requested_by
 * @property string $approved_by
 * @property string|null $terminal_id null for an approval given in the admin panel (stock, F14 D1)
 * @property string|null $shift_id
 * @property CarbonInterface $created_at
 */
class Approval extends CoreModel
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'action' => ApprovalAction::class,
            'amount' => 'decimal:2',
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<Reason, $this> */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(Reason::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }
}
