<?php

namespace App\Core\Scheduling\Actions;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Models\ScheduledChange;
use App\Core\Settings\Actions\UpdateSetting;
use Throwable;
use UnexpectedValueException;

/**
 * Apply one pending "Apply from" change: when it falls due (ApplyScheduledChanges), or
 * earlier from Admin → Scheduled changes → Apply now. A failure is stored on the row
 * and reported, never thrown, so one bad change can't stop the others.
 */
final class ApplyScheduledChange
{
    public function __construct(private readonly UpdateSetting $updateSetting) {}

    /** @return bool true when the change was applied */
    public function handle(ScheduledChange $change): bool
    {
        if ($change->status !== ScheduledChangeStatus::Pending) {
            return false;
        }

        try {
            match ($change->target_type) {
                ScheduledChange::TARGET_SETTING => $this->updateSetting->handle(
                    $change->payload['key'],
                    $change->payload['value'],
                    SettingScope::from($change->payload['scope']),
                    $change->payload['scope_ref'] ?: null,
                    $change->creator,
                    $change->origin,
                ),
                default => throw new UnexpectedValueException("No handler for scheduled {$change->target_type} changes yet."),
            };
        } catch (Throwable $e) {
            $change->forceFill(['status' => ScheduledChangeStatus::Failed, 'last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();
            report($e);

            return false;
        }

        $change->forceFill(['status' => ScheduledChangeStatus::Applied, 'applied_at' => now(), 'last_error' => null])->save();

        return true;
    }
}
