<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Base staff roles. Permissions are added per module as features are built
     * (e.g. "orders.void", "billing.discount", "rooms.book").
     */
    public const ROLES = ['admin', 'manager', 'cashier', 'waiter', 'reception', 'kitchen', 'bar'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
