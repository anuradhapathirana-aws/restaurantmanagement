<?php

namespace App\Modules\Orders\Events;

use App\Modules\Orders\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An order was voided (F9), sent inside the void's transaction so what follows from it commits
 * with it: the Tables module (when on) frees the order's tables. Not broadcast: OrderChanged is.
 */
final class OrderVoided
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
