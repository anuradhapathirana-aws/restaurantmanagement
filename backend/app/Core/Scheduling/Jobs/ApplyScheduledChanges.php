<?php

namespace App\Core\Scheduling\Jobs;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Models\ScheduledChange;
use App\Core\Scheduling\Actions\ApplyScheduledChange;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Applies every due "Apply from" change, oldest first. Scheduled every minute; it runs
 * on the hotel server, so a change scheduled before the internet went down still applies on time.
 * Menu changes are added by the Menu module (F2).
 */
final class ApplyScheduledChanges implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function handle(ApplyScheduledChange $apply): void
    {
        ScheduledChange::query()
            ->with('creator')
            ->where('status', ScheduledChangeStatus::Pending)
            ->where('apply_at', '<=', now())
            ->orderBy('apply_at')
            ->limit(500)
            ->get()
            ->each(function (ScheduledChange $change) use ($apply): void {
                // Not an arrow function: each() stops at the first `false`, and a failed change must not stop the rest.
                $apply->handle($change);
            });
    }
}
