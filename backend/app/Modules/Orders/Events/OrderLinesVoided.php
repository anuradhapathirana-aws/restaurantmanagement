<?php

namespace App\Modules\Orders\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sent lines were voided (a line void or an order void, F9). Lines voided before Send are not in
 * it: they never took stock. Heard only after the void commits: Inventory (when on) queues the
 * return of bought-in items (F14).
 */
final class OrderLinesVoided implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<string> $lineIds */
    public function __construct(
        public readonly string $orderId,
        public readonly array $lineIds,
    ) {}
}
