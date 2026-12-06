<?php

namespace App\Core\Scheduling\Jobs;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Models\ScheduledChange;
use App\Core\Settings\Actions\UpdateSetting;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Applies every due "Apply from" change, oldest first. Scheduled every minute; it runs
 * on the hotel server, so a change scheduled before the internet went down still applies on time.
 * Menu changes are added by the Menu module (F2).
 */
final class ApplyScheduledChanges implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function handle(UpdateSetting $updateSetting): void
    {
        ScheduledChange::query()
            ->with('creator')
            ->where('status', ScheduledChangeStatus::Pending)
            ->where('apply_at', '<=', now())
            ->orderBy('apply_at')
            ->limit(500)
            ->get()
            ->each(function (ScheduledChange $change) use ($updateSetting): void {
                try {
                    match ($change->target_type) {
                        ScheduledChange::TARGET_SETTING => $updateSetting->handle(
                            $change->payload['key'],
                            $change->payload['value'],
                            SettingScope::from($change->payload['scope']),
                            $change->payload['scope_ref'] ?: null,
                            $change->creator,
                            $change->origin,
                        ),
                        default => throw new \UnexpectedValueException("No handler for scheduled {$change->target_type} changes yet."),
                    };

                    $change->forceFill(['status' => ScheduledChangeStatus::Applied, 'applied_at' => now(), 'last_error' => null])->save();
                } catch (Throwable $e) {
                    $change->forceFill(['status' => ScheduledChangeStatus::Failed, 'last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();
                    report($e);
                }
            });
    }
}
