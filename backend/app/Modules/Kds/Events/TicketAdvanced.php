<?php

namespace App\Modules\Kds\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A ticket moved on a kitchen or bar screen: the other screens and the rail badges follow. */
final class TicketAdvanced implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $outletId,
        public readonly string $ticketId,
        public readonly string $status,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("outlet.{$this->outletId}");
    }

    public function broadcastAs(): string
    {
        return 'TicketAdvanced';
    }

    /** @return array{ticket: string, status: string} */
    public function broadcastWith(): array
    {
        return ['ticket' => $this->ticketId, 'status' => $this->status];
    }
}
