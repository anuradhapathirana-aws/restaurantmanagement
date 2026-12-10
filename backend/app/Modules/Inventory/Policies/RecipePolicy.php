<?php

namespace App\Modules\Inventory\Policies;

use App\Models\User;
use App\Modules\Inventory\Models\Recipe;

/**
 * Recipes (inventory-plan §11): managers and admins (`inventory.recipes`), not the storekeeper.
 * A recipe is never deleted: a change saves a new version, and Stop taking stock switches it off.
 */
final class RecipePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('inventory.recipes');
    }

    public function view(User $user, Recipe $recipe): bool
    {
        return $user->can('inventory.recipes');
    }

    public function create(User $user): bool
    {
        return $user->can('inventory.recipes');
    }

    public function update(User $user, Recipe $recipe): bool
    {
        return $user->can('inventory.recipes');
    }

    public function delete(User $user, Recipe $recipe): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
