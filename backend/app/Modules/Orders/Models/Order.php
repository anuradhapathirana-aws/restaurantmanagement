<?php

namespace App\Modules\Orders\Models;

use App\Core\Enums\OrderType;
use App\Core\Models\CoreModel;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Modules\Orders\Enums\DiscountType;
use App\Modules\Orders\Enums\GuestPrivacy;
use App\Modules\Orders\Enums\OrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One bill, whatever its type. Never deleted (voided instead), so not soft-deletable.
 * Totals are always set by RecalculateOrder.
 *
 * @property string $outlet_id
 * @property string $number
 * @property OrderType $order_type
 * @property OrderStatus $status
 * @property GuestPrivacy $guest_privacy
 * @property string|null $customer_id
 * @property string|null $customer_name
 * @property string|null $customer_phone
 * @property string|null $delivery_address
 * @property CarbonInterface|null $pickup_at
 * @property string|null $external_ref
 * @property string|null $rider_note
 * @property string|null $room_booking_room_id
 * @property int $guests
 * @property string|null $buffet_session_id
 * @property int $adults buffet guests
 * @property int $children
 * @property string $terminal_id
 * @property string|null $shift_id
 * @property string $opened_by
 * @property string|null $note the order note, printed on its tickets ("NOTE: …")
 * @property CarbonInterface|null $bill_printed_at
 * @property DiscountType|null $discount_type
 * @property string|null $discount_value
 * @property string|null $discount_reason_id the reason chip of the order discount (F9)
 * @property string|null $discount_approval_id set when a manager approved it (F9)
 * @property CarbonInterface|null $voided_at
 * @property string|null $void_approval_id
 * @property string $service_rate
 * @property string $subtotal
 * @property string $line_discount_total
 * @property string $discount_amount
 * @property string $service_amount
 * @property string $tax_amount
 * @property string $total
 * @property string $rounding_amount
 * @property string $advance_applied
 * @property string $balance_due
 */
class Order extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'order_type' => OrderType::class,
            'status' => OrderStatus::class,
            'guest_privacy' => GuestPrivacy::class,
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'service_rate' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'line_discount_total' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'service_amount' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'rounding_amount' => 'decimal:2',
            'advance_applied' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'guests' => 'integer',
            'adults' => 'integer',
            'children' => 'integer',
            'pickup_at' => 'datetime',
            'held_at' => 'datetime',
            'bill_printed_at' => 'datetime',
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Outlet, $this> */
    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    /** @return HasMany<OrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('position');
    }

    /** @return HasMany<OrderTaxLine, $this> */
    public function taxLines(): HasMany
    {
        return $this->hasMany(OrderTaxLine::class);
    }
}
