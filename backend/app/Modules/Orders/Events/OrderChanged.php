<?php

namespace App\Modules\Orders\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * An order's lines, guests or totals changed (Send; seat, merge, move and release on the floor
 * plan). Terminals refresh what shows it: the floor plan's tiles (F6), Open orders (F13).
 */
final class OrderChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $outletId,
        public readonly string $orderId,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("outlet.{$this->outletId}");
    }

    public function broadcastAs(): string
    {
        return 'OrderChanged';
    }

    /** @return array{order: string} */
    public function broadcastWith(): array
    {
        return ['order' => $this->orderId];
    }
}
