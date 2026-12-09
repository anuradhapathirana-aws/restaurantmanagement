<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An order is fully paid (F10), sent inside the payment's transaction so what follows from it
 * commits with it: the Tables module (when on) frees the order's tables. Not broadcast:
 * OrderChanged is.
 */
final class OrderPaid
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
