<?php

namespace App\Modules\Orders\Support;

use App\Core\Models\Terminal;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use Illuminate\Validation\ValidationException;

/** Locks an order of this terminal's outlet that is still open (discounts and voids, F9). */
final class OpenOrders
{
    public const NOT_OPEN = 'This order is no longer open. Refresh and try again.';

    /** @throws ValidationException */
    public static function lock(Order $order, Terminal $terminal): Order
    {
        $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->sole();
        if ($locked->outlet_id !== $terminal->outlet_id) {
            abort(404);
        }

        $message = match ($locked->status) {
            OrderStatus::Open, OrderStatus::BillPrinted => null,
            OrderStatus::Paid => 'This order is already paid.',
            OrderStatus::Voided => 'This order was voided.',
            default => self::NOT_OPEN,
        };
        if ($message !== null) {
            throw ValidationException::withMessages(['order' => $message]);
        }

        return $locked;
    }
}
