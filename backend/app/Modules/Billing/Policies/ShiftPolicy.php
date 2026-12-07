<?php

namespace App\Modules\Billing\Policies;

use App\Models\User;

final class ShiftPolicy
{
    /** Open a shift: roles with a cash drawer (cashier, receptionist, manager). */
    public function create(User $user): bool
    {
        return $user->can('drawer.open');
    }
}
