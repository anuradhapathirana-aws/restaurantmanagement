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

        // F1: POS permissions of spec §0.7 (the prototype's PERMS). Later features enforce them.
        'pos.use' => ['manager', 'cashier', 'waiter'],          // Order, Tables, Kitchen screens
        'orders.bill' => ['manager', 'cashier', 'waiter'],      // Send and Print bill
        'orders.pay' => ['manager', 'cashier'],                 // take payment
        'drawer.open' => ['manager', 'cashier', 'reception'],   // open a shift, open the drawer
        'cashup.close' => ['manager', 'cashier', 'reception'],
        'approvals.grant' => ['manager'],                       // manager PIN for voids, discounts, refunds
        'rooms.book' => ['manager', 'reception'],
        'rooms.checkin' => ['manager', 'reception'],
        'staff.manage' => ['manager'],                          // Admin → Staff; a manager can't edit an admin

        // F2: Admin → Menu (categories, dishes, option groups) and Admin → Settings → Tax rates
        'menu.manage' => ['manager'],

        // F5: Admin → Print jobs (failed prints, Print again)
        'print_jobs.manage' => ['manager'],

        // F6: Admin → Tables (floor sections and tables)
        'tables.manage' => ['manager'],

        // F9: Admin → Reasons (the chips of the discount and void dialogs)
        'reasons.manage' => ['manager'],

        // F10: Admin → Payment methods (the chips of the payment dialog)
        'payment_methods.manage' => ['manager'],

        // F8: table reservations with an advance (spec §8, owner D4). The advance needs a cash
        // drawer, so waiters don't book; they seat arrived guests and give a table to a walk-in.
        'reservations.book' => ['manager', 'cashier'],          // book, cancel, no-show, change tables
        'reservations.seat' => ['manager', 'cashier', 'waiter'], // seat the guests, give a table to a walk-in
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
