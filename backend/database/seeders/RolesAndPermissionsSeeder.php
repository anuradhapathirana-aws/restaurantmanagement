<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Staff roles (prototype-spec §0.7). The storekeeper role is added with Inventory (F14).
     */
    public const ROLES = ['admin', 'manager', 'cashier', 'waiter', 'reception', 'kitchen', 'bar'];

    /**
     * Permissions ("module.action") with the roles that get them. Admin gets every permission.
     * Each feature adds its own here.
     *
     * @var array<string, list<string>>
     */
    public const PERMISSIONS = [
        // F0: admin panel, core
        'settings.manage' => ['manager'],          // managers: outlet and terminal scopes of manager-editable groups only
        'outlets.manage' => [],
        'terminals.manage' => ['manager'],
        'printers.manage' => [],
        'scheduled_changes.manage' => [],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }

        foreach (self::PERMISSIONS as $permission => $roles) {
            Permission::findOrCreate($permission, 'web');
            foreach ($roles as $role) {
                Role::findByName($role, 'web')->givePermissionTo($permission);
            }
        }

        Role::findByName('admin', 'web')->syncPermissions(Permission::all());

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
