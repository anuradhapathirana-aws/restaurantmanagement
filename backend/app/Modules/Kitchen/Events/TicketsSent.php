<?php

namespace App\Modules\Kitchen\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * New kitchen or bar tickets (Send, a void in F9). Sent only after the Send commits: printing
 * listens to it (Printing\Listeners\QueueTicketPrints) and the kitchen and bar displays
 * reload their tickets.
 */
final class TicketsSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    /** @param list<string> $ticketIds */
    public function __construct(
        public readonly string $outletId,
        public readonly array $ticketIds,
        public readonly ?string $userId = null,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("outlet.{$this->outletId}");
    }

    public function broadcastAs(): string
    {
        return 'TicketsSent';
    }

    /** @return array{tickets: list<string>} */
    public function broadcastWith(): array
    {
        return ['tickets' => $this->ticketIds];
    }
}
