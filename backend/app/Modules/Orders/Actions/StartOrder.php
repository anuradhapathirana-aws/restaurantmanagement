<?php

namespace App\Modules\Orders\Actions;

use App\Core\Enums\OrderType;
use App\Core\Models\OutletOrderType;
use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use App\Modules\Billing\Shifts;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;

/**
 * A new open order, not saved yet: its number (A-0119), the terminal, the shift, who opened it
 * and the outlet's service rate for the type. Send makes one on a first Send (F5); seating a
 * table makes one at once (F6). Call it inside the caller's transaction.
 */
final class StartOrder
{
    public function __construct(
        private readonly TakeNumber $numbers,
        private readonly Shifts $shifts,
    ) {}

    /** @param  string|null  $id  the ULID the terminal made (F5 D2), or null for a new one */
    public function handle(Terminal $terminal, User $by, OrderType $type, ?string $id = null): Order
    {
        $order = new Order([
            'outlet_id' => $terminal->outlet_id,
            'number' => $this->numbers->handle(DocumentType::Order),
            'order_type' => $type,
            'status' => OrderStatus::Open,
            'terminal_id' => $terminal->getKey(),
            'shift_id' => $this->shifts->openOn($terminal)?->getKey(),
            'opened_by' => $by->getKey(),
            'service_rate' => OutletOrderType::query()->where('outlet_id', $terminal->outlet_id)->where('order_type', $type)->value('service_charge_rate') ?? '0',
        ]);
        if ($id !== null) {
            $order->forceFill(['id' => $id]);
        }

        return $order;
    }
}
