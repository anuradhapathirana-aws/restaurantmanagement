<?php

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A bill was printed (spec §10, Print bill), sent after the commit: Printing prints it on the
 * terminal's receipt printer, and Tables shows the table as "Bill printed".
 */
final class BillPrinted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $orderId,
        public readonly string $terminalId,
        public readonly string $userId,
    ) {}
}
