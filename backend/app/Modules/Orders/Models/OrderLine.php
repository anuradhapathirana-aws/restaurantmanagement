<?php

namespace App\Modules\Orders\Models;

use App\Core\Models\CoreModel;
use App\Modules\Menu\Enums\GuestKind;
use App\Modules\Orders\Enums\LineStatus;
use App\Modules\Orders\Enums\OrderLineKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A line with its price, options and tax copied at the time of sale (CLAUDE.md, Money).
 * Sent lines are never edited, only voided.
 *
 * @property string $order_id
 * @property string $menu_item_id
 * @property int $position
 * @property OrderLineKind $kind
 * @property GuestKind|null $guest_kind adult or child, on a buffet cover line
 * @property string $item_code
 * @property string $item_name
 * @property string $unit_price before options
 * @property string $modifiers_total
 * @property int $quantity
 * @property string $discount_percent
 * @property string $discount_amount
 * @property string|null $discount_approval_id set when a manager approved it (F9)
 * @property string|null $void_approval_id
 * @property string $line_total
 * @property string $tax_rate_id
 * @property string $tax_rate
 * @property LineStatus $status
 * @property string|null $station_id NULL = no ticket (buffet covers, counter items)
 * @property string|null $ticket_number the KOT/BOT it went on ("KOT-0038"), copied when part of it moves (F6)
 * @property string|null $note
 * @property CarbonInterface|null $sent_at
 * @property CarbonInterface|null $voided_at
 * @property string|null $moved_from_order_id the order it came from (Move items, Merge tables)
 * @property string $created_by
 */
class OrderLine extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => LineStatus::class,
            'kind' => OrderLineKind::class,
            'guest_kind' => GuestKind::class,
            'quantity' => 'integer',
            'position' => 'integer',
            'unit_price' => 'decimal:2',
            'modifiers_total' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'sent_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderLineModifier, $this> */
    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderLineModifier::class)->orderBy('position');
    }
}
