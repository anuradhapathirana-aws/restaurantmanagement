<?php

namespace Database\Seeders;

use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * [local development only] The prototype's staff (its STAFF list), with its sample photos.
 * Each person has their own PIN, because no two staff at an outlet may share one
 * (decision D6): Nimali 1111, Dilani 2222, Kasun 3333, Sachini 4444, Ruwan 5555.
 * Real staff are added in Admin → Staff.
 */
class StaffSeeder extends Seeder
{
    /** @var list<array{name: string, short: string, role: string, pin: ?string, photo: ?string, email: ?string}> */
    public const STAFF = [
        ['name' => 'Nimali Perera', 'short' => 'Nimali', 'role' => 'cashier', 'pin' => '1111', 'photo' => 'staff-nimali.jpg', 'email' => null],
        ['name' => 'Dilani Fernando', 'short' => 'Dilani', 'role' => 'cashier', 'pin' => '2222', 'photo' => 'staff-dilani.jpg', 'email' => null],
        ['name' => 'Kasun Jayawardena', 'short' => 'Kasun', 'role' => 'waiter', 'pin' => '3333', 'photo' => 'staff-kasun.jpg', 'email' => null],
        ['name' => 'Sachini Gunawardena', 'short' => 'Sachini', 'role' => 'reception', 'pin' => '4444', 'photo' => null, 'email' => null],
        ['name' => 'Ruwan Silva', 'short' => 'Ruwan', 'role' => 'manager', 'pin' => '5555', 'photo' => 'staff-ruwan.jpg', 'email' => 'ruwan@pos.local'],
        // Inventory (F14): signs in to the admin panel only, so no PIN (owner D3).
        ['name' => 'Pradeep Kumara', 'short' => 'Pradeep', 'role' => 'storekeeper', 'pin' => null, 'photo' => null, 'email' => 'store@pos.local'],
    ];

    public function run(): void
    {
        // POS-01's outlet, so the staff appear on its sign-in screen even if the outlet's code was changed in Admin.
        $outlet = Terminal::query()->where('code', 'POS-01')->first()->outlet ?? Outlet::query()->where('code', 'MAIN')->firstOrFail();
        $disk = Storage::disk('local');

        foreach (self::STAFF as $person) {
            $photoPath = null;
            if ($person['photo'] !== null) {
                $source = base_path("../docs/prototype/assets/{$person['photo']}");
                $photoPath = "staff-photos/{$person['photo']}";
                if (File::exists($source) && ! $disk->exists($photoPath)) {
                    $disk->put($photoPath, File::get($source));
                }
            }

            $user = User::query()->firstOrNew(['name' => $person['name']]);
            $user->fill([
                'short_name' => $person['short'],
                'email' => $person['email'],
                'photo_path' => $photoPath,
                'default_outlet_id' => $outlet->getKey(),
            ]);
            if (! $user->exists) {
                $user->fill(['password' => 'password', 'pin' => $person['pin']]);
            }
            $user->save();
            $user->syncRoles([$person['role']]);
            $user->outlets()->syncWithoutDetaching([$outlet->getKey()]);
        }
    }
}
