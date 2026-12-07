<?php

namespace App\Modules\Auth\Actions;

use App\Models\User;
use App\Modules\Auth\Models\StaffSession;
use App\Modules\Auth\StaffSessionEnd;

/** Lock, expiry or an admin switching the person off: the session stops working at once. */
final class EndStaffSession
{
    public function handle(StaffSession $session, StaffSessionEnd $reason, ?User $by = null): void
    {
        $ended = StaffSession::query()->open()->whereKey($session->getKey())
            ->update(['ended_at' => now(), 'end_reason' => $reason->value]);

        if ($ended === 0) {
            return;
        }

        $session->refresh();

        activity('auth')->performedOn($session)->causedBy($by ?? $session->user)->event('signed-out')
            ->withProperties(['terminal_id' => $session->terminal_id, 'reason' => $reason->value])
            ->log('Signed out ('.$reason->value.')');
    }

    /** Every open session of a person, e.g. when they are switched off in Admin → Staff. */
    public function allOf(User $user, StaffSessionEnd $reason, User $by): void
    {
        StaffSession::query()->open()->where('user_id', $user->getKey())->with('user')->get()
            ->each(fn (StaffSession $session) => $this->handle($session, $reason, $by));
    }
}
