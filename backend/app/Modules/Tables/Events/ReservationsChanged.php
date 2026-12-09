<?php

namespace App\Modules\Tables\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** A reservation was booked, seated, changed or ended (F8): terminals reload the floor plan and Open orders. */
final class ReservationsChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public readonly string $outletId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("outlet.{$this->outletId}");
    }

    public function broadcastAs(): string
    {
        return 'ReservationsChanged';
    }

    /** @return array<string, never> */
    public function broadcastWith(): array
    {
        return [];
    }
}
