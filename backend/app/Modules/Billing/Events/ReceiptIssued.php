<?php

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A payment was taken and its receipt made (spec §10), sent after the commit: Printing prints the
 * receipt (receipts.auto_print, receipts.copies) and opens the cash drawer when a tender asks for it.
 */
final class ReceiptIssued implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $receiptId,
        public readonly string $userId,
        public readonly bool $opensDrawer,
    ) {}
}
