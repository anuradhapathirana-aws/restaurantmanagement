<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, BuffetSessionSeeder::class, TableSeeder::class, ReasonSeeder::class, PaymentMethodSeeder::class, InventorySeeder::class]);

        // Local development admin only. Real client installs create their
        // admin through the installer with a strong password.
        if (app()->environment('local')) {
            $admin = User::firstOrCreate(
                ['email' => 'admin@pos.local'],
                ['name' => 'Admin', 'password' => 'password', 'pin' => '1234'],
            );

            $admin->syncRoles(['admin']);

            $this->call(StaffSeeder::class);
        }
    }
}
