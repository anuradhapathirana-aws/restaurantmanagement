<?php

namespace App\Core\Scheduling\Actions;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Models\ScheduledChange;
use App\Core\Settings\Actions\UpdateSetting;
use Illuminate\Support\Facades\DB;
use Throwable;
use UnexpectedValueException;

/**
 * Apply one pending "Apply from" change: when it falls due (ApplyScheduledChanges), or
 * earlier from Admin → Scheduled changes → Apply now. A failure is stored on the row
 * and reported, never thrown, so one bad change can't stop the others.
 *
 * The row is re-read under lockForUpdate, so a Cancel, an Apply now and the scheduled
 * job racing on the same change apply it at most once (and never after a Cancel).
 */
final class ApplyScheduledChange
{
    public function __construct(private readonly UpdateSetting $updateSetting) {}

    /** @return bool true when the change was applied */
    public function handle(ScheduledChange $change): bool
    {
        $failure = null;

        $applied = DB::transaction(function () use ($change, &$failure): bool {
            $locked = ScheduledChange::query()->with('creator')->whereKey($change->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->status !== ScheduledChangeStatus::Pending) {
                return false;
            }

            try {
                // A nested transaction (savepoint): a failure undoes only the change's own writes.
                DB::transaction(fn () => $this->apply($locked));
            } catch (Throwable $e) {
                $failure = $e;
                $locked->forceFill(['status' => ScheduledChangeStatus::Failed, 'last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();

                return false;
            }

            $locked->forceFill(['status' => ScheduledChangeStatus::Applied, 'applied_at' => now(), 'last_error' => null])->save();

            return true;
        });

        if ($failure !== null) {
            report($failure);
        }
        $change->refresh();

        return $applied;
    }

    private function apply(ScheduledChange $change): void
    {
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
    }
}
