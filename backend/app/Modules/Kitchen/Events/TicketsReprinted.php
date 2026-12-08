<?php

namespace App\Modules\Kitchen\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** Reprint (spec §5): copies of these tickets, marked COPY. Heard after the commit by printing. */
final class TicketsReprinted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /** @param list<string> $ticketIds */
    public function __construct(
        public readonly array $ticketIds,
        public readonly string $userId,
    ) {}
}
