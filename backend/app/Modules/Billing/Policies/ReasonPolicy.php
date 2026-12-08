<?php

namespace App\Modules\Billing\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Admin → Reasons: admin and manager (reasons.manage). Nothing is deleted: a reason is switched off. */
final class ReasonPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('reasons.manage');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can('reasons.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('reasons.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can('reasons.manage');
    }

    public function delete(User $user, Model $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Model $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return false;
    }
}
