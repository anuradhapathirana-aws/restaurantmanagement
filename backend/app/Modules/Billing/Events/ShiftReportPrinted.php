<?php

namespace App\Modules\Billing\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Sent after the commit when an X or Z report is made (spec §11): Printing prints it on the terminal's receipt printer. */
final class ShiftReportPrinted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $reportId,
        public readonly string $terminalId,
        public readonly string $userId,
    ) {}
}
