<?php

namespace App\Modules\Orders\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Lines of an order went to the kitchen or bar (Send). Heard only after the Send commits:
 * Inventory (when on) queues the stock they take (F14). Not broadcast: OrderChanged is.
 */
final class OrderLinesSent implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<string> $lineIds */
    public function __construct(
        public readonly string $orderId,
        public readonly array $lineIds,
    ) {}
}
