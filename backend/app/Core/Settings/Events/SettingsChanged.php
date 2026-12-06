<?php

namespace App\Core\Settings\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells an outlet's terminals that their settings changed, so they reload
 * GET /api/terminal/config. Sent only after the change has committed.
 */
final class SettingsChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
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
        return 'SettingsChanged';
    }

    /** @return array{version: int} */
    public function broadcastWith(): array
    {
        return ['version' => $this->version];
    }
}
