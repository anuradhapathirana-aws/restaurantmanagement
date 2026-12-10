<?php

namespace App\Modules\Inventory\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Inventory master data (items, units, categories, locations, departments, suppliers):
 * anyone with inventory.view sees it, inventory.items edits it (storekeeper, manager, admin).
 * Nothing is deleted: rows are switched off.
 */
final class InventoryMasterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('inventory.view');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can('inventory.view');
    }

    public function create(User $user): bool
    {
        return $user->can('inventory.items');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can('inventory.items');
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
