<?php

namespace App\Core\Scheduling\Actions;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Models\ScheduledChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Admin → Scheduled changes → Cancel: a pending change will not be applied. */
final class CancelScheduledChange
{
    /** @throws ValidationException */
    public function handle(ScheduledChange $change, User $by): void
    {
        DB::transaction(function () use ($change, $by): void {
            $locked = ScheduledChange::query()->whereKey($change->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== ScheduledChangeStatus::Pending) {
                throw ValidationException::withMessages(['status' => 'Only a pending change can be cancelled.']);
            }

            $locked->forceFill(['status' => ScheduledChangeStatus::Cancelled])->save();

            activity('settings')->performedOn($locked)->causedBy($by)->event('cancelled')
                ->withProperties(['payload' => $locked->payload, 'apply_at' => $locked->apply_at->toIso8601String()])
                ->log('Scheduled change cancelled');
        });

        $change->refresh();
    }
}
