<?php

namespace App\Core\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A policy where one permission ("module.manage") allows viewing, creating and editing.
 * Rows are never deleted: they are switched off (is_active), because orders, receipts
 * and tickets point to them.
 */
abstract class ManagedByPermission
{
    abstract protected function permission(): string;

    public function viewAny(User $user): bool
    {
        return $user->can($this->permission());
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can($this->permission());
    }

    public function create(User $user): bool
    {
        return $user->can($this->permission());
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can($this->permission());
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
