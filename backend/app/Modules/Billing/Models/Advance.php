<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\AdvanceStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A deposit taken for a table reservation (spec §8), with its own receipt number (ADV-000231).
 * A customer deposit (liability), never a sale (architecture-plan §3.2). Append-only: the amount
 * never changes; the status settles once (used, refunded or kept).
 *
 * used_on_order_id is the order the advance is on: set when the guests are seated, cleared if that
 * order is voided or released, and the advance turns used when the order is paid.
 *
 * @property string $outlet_id
 * @property string $number
 * @property string $advanceable_type
 * @property string $advanceable_id
 * @property string $amount
 * @property string $payment_method_id
 * @property string|null $reference
 * @property AdvanceStatus $status
 * @property string $shift_id
 * @property string $terminal_id
 * @property string $taken_by
 * @property string|null $used_on_order_id
 * @property CarbonInterface|null $used_at
 * @property string $returned_amount
 * @property string|null $settled_shift_id
 * @property string|null $settled_by
 * @property string|null $refund_approval_id
 * @property CarbonInterface|null $settled_at
 * @property CarbonInterface $created_at
 * @property-read PaymentMethod $method
 * @property-read User $takenBy
 * @property-read Terminal $terminal
 */
class Advance extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => AdvanceStatus::class,
            'amount' => 'decimal:2',
            'returned_amount' => 'decimal:2',
            'used_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function advanceable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by')->withTrashed();
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class)->withTrashed();
    }
}
