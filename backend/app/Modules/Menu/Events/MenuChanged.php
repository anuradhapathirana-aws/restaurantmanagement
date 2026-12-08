<?php

namespace App\Modules\Menu\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells an outlet's terminals that the menu changed, so they reload GET /api/menu.
 * Sent only after the change has committed. Terminals also compare versions on their own
 * (device.version_check_minutes), in case this message is missed.
 */
final class MenuChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $outletId,
        public readonly int $version,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("outlet.{$this->outletId}");
    }

    public function broadcastAs(): string
    {
        return 'MenuChanged';
    }

    /** @return array{version: int} */
    public function broadcastWith(): array
    {
        return ['version' => $this->version];
    }
}
