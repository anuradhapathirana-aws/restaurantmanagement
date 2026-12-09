<?php

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Sent after the commit when the Drawer key logs a no-sale (spec §11): Printing sends the drawer pulse. */
final class CashDrawerOpened implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $eventId,
        public readonly string $terminalId,
        public readonly string $userId,
    ) {}
}
