<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest setup
|--------------------------------------------------------------------------
| Feature tests boot the Laravel app through Tests\TestCase, each in a rolled-back
| transaction on the test database (phpunit.xml). Unit and Arch
| tests stay plain and fast. Existing PHPUnit-style test classes keep working.
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/**
 * A signed-in staff member with one role, with the real roles and permissions seeded.
 */
function signInAs(string $role): User
{
    (new RolesAndPermissionsSeeder)->run();

    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}
