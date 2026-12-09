<?php

namespace App\Modules\Billing\Models;

use App\Core\Models\CoreModel;
use App\Modules\Billing\Enums\PaymentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One tender of a payment (spec §10): its method and the amount applied to the bill. A cash
 * tender also keeps what the guest handed over and the change. Append-only (database-plan rule 7);
 * stored against the till's shift so cash-up (F11) can add it up.
 *
 * @property string $outlet_id
 * @property string|null $order_id
 * @property string|null $bill_split_part_id
 * @property string|null $receipt_id
 * @property string $shift_id
 * @property string $terminal_id
 * @property string $payment_method_id
 * @property string $amount applied to the bill
 * @property string|null $tendered cash handed over
 * @property string $change_given
 * @property string $rounding_amount
 * @property string|null $reference never a card number
 * @property PaymentStatus $status
 * @property string $received_by
 * @property CarbonInterface $created_at
 */
class Payment extends CoreModel
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'tendered' => 'decimal:2',
            'change_given' => 'decimal:2',
            'rounding_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id')->withTrashed();
    }
}
