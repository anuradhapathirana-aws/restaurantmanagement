<?php

namespace App\Modules\Tables\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Admin → Tables: admin and manager (tables.manage). Nothing is deleted: sections and tables are switched off. */
final class TablesPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('tables.manage');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can('tables.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('tables.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can('tables.manage');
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
