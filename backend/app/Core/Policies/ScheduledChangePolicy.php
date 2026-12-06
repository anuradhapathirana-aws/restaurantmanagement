<?php

namespace App\Core\Policies;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Models\ScheduledChange;
use App\Models\User;

/** Scheduled changes are made from POS settings ("Apply from"); this list only shows, applies or cancels them. */
final class ScheduledChangePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('scheduled_changes.manage');
    }

    public function view(User $user, ScheduledChange $change): bool
    {
        return $user->can('scheduled_changes.manage');
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, ScheduledChange $change): bool
    {
        return false;
    }

    public function delete(User $user, ScheduledChange $change): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    /** Apply now / Cancel. */
    public function manage(User $user, ScheduledChange $change): bool
    {
        return $user->can('scheduled_changes.manage') && $change->status === ScheduledChangeStatus::Pending;
    }
}
