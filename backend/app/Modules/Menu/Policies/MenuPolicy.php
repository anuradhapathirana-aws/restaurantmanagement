<?php

namespace App\Modules\Menu\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin → Menu and Tax rates: admin and manager (menu.manage). Nothing is deleted: dishes,
 * options and rates are switched off, because old bills name them.
 */
final class MenuPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('menu.manage');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can('menu.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('menu.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can('menu.manage');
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
