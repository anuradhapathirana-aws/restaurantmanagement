<?php

namespace App\Modules\Kitchen\Models;

use App\Core\Models\CoreModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line as the kitchen reads it, copied when the ticket is made: "2 x Chicken kottu",
 * "- Extra spicy", "* no onions". A line shows on its first ticket and again on a void ticket.
 *
 * @property string $kitchen_ticket_id
 * @property string $order_line_id
 * @property int $quantity
 * @property string $item_name
 * @property string|null $modifiers_text options, ", " between them
 * @property string|null $note
 * @property int $position
 */
class KitchenTicketLine extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<KitchenTicket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(KitchenTicket::class, 'kitchen_ticket_id');
    }

    /** @return list<string> */
    public function options(): array
    {
        return $this->modifiers_text === null || $this->modifiers_text === '' ? [] : explode(', ', $this->modifiers_text);
    }
}
