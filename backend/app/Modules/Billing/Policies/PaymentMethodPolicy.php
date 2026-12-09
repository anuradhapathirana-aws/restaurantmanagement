<?php

namespace App\Modules\Billing\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Admin → Payment methods: admin and manager (payment_methods.manage). Nothing is deleted: a method is switched off. */
final class PaymentMethodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payment_methods.manage');
    }

    public function view(User $user, Model $model): bool
    {
        return $user->can('payment_methods.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('payment_methods.manage');
    }

    public function update(User $user, Model $model): bool
    {
        return $user->can('payment_methods.manage');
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
