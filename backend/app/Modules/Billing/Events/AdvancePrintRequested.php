<?php

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sent after the commit when an advance moves money or asks for its slip (spec §8): Printing
 * prints the advance receipt on the terminal's receipt printer (taken, or "Advance receipt" for a
 * reprint), and opens the cash drawer when cash goes in or out (taken or refunded in cash).
 */
final class AdvancePrintRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $advanceId,
        public readonly string $terminalId,
        public readonly string $userId,
        public readonly bool $receipt,
        public readonly bool $opensDrawer,
    ) {}
}
