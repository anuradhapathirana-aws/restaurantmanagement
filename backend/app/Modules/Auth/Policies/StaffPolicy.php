<?php

namespace App\Modules\Auth\Policies;

use App\Models\User;

/**
 * Admin → Staff (decision D7): admin and manager (staff.manage). A manager can't edit
 * an admin; nobody is deleted, they are switched off.
 */
final class StaffPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('staff.manage');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('staff.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('staff.manage');
    }

    public function update(User $user, User $model): bool
    {
        return $user->can('staff.manage') && ($user->hasRole('admin') || ! $model->hasRole('admin'));
    }

    public function delete(User $user, User $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, User $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}
