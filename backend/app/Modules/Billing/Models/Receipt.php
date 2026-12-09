<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A receipt (spec §10): "B01-001087", the terminal's bill prefix and its own sequence, so numbers
 * stay unique when terminals work offline. One per payment: the whole bill, or one split part.
 *
 * @property string $outlet_id
 * @property string $number
 * @property string|null $order_id
 * @property string|null $bill_split_part_id
 * @property string $terminal_id
 * @property string $shift_id
 * @property string $total what this receipt settles
 * @property string $change_given
 * @property string $issued_by
 * @property CarbonInterface $issued_at
 * @property int $reprint_count
 */
class Receipt extends CoreModel
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'change_given' => 'decimal:2',
            'issued_at' => 'datetime',
            'reprint_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<BillSplitPart, $this> */
    public function part(): BelongsTo
    {
        return $this->belongsTo(BillSplitPart::class, 'bill_split_part_id');
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }
}
