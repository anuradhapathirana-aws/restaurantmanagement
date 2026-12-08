<?php

namespace App\Modules\Printing\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A print job failed after its last try (F5 D6). The outlet's POS terminals and displays show
 * the alert with Print again.
 */
final class PrintFailed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public readonly string $outletId,
        public readonly string $jobId,
        public readonly string $message,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("outlet.{$this->outletId}");
    }

    public function broadcastAs(): string
    {
        return 'PrintFailed';
    }

    /** @return array{job: string, message: string} */
    public function broadcastWith(): array
    {
        return ['job' => $this->jobId, 'message' => $this->message];
    }
}
