<?php

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Orders\Http\Controllers\CustomerLookupController;
use App\Modules\Orders\Models\Customer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;

/** @return array<string, string> the headers of a signed-in request on a new terminal */
function lookupSignIn(string $role = 'cashier', ?User $user = null): array
{
    (new RolesAndPermissionsSeeder)->run();
    $pos = Terminal::factory()->create();
    Sanctum::actingAs($pos);

    $user ??= User::factory()->create(['pin' => '1234']);
    $user->assignRole($role);
    $user->outlets()->attach($pos->outlet_id);

    return ['X-Staff-Session' => test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->json('data.session')];
}

beforeEach(function (): void {
    Customer::query()->create(['name' => 'Kasun Perera', 'phone' => '0771234567', 'phone_normalized' => '+94771234567', 'address' => 'No. 45, Temple Road', 'email' => 'kasun@example.com']);
});

it('offers the saved guest with exactly this number, however it is typed', function (string $typed): void {
    $this->postJson('api/customers/lookup', ['phone' => $typed], lookupSignIn())
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['data' => ['name' => 'Kasun Perera', 'address' => 'No. 45, Temple Road']]);
})->with(['077 123 4567', '+94771234567']);

it('finds a guest saved with a foreign number', function (): void {
    Customer::query()->create(['name' => 'Sam Hill', 'phone' => '+44 20 7946 0958', 'phone_normalized' => '+442079460958']);

    $this->postJson('api/customers/lookup', ['phone' => '+44 20 7946 0958'], lookupSignIn())
        ->assertOk()
        ->assertExactJson(['data' => ['name' => 'Sam Hill', 'address' => null]]);
});

it('answers no guest for a number with no saved guest, part of a number, or an anonymised guest', function (string $typed): void {
    Customer::query()->create(['name' => '', 'phone_normalized' => '+94712223344', 'anonymised_at' => now()]);

    $this->postJson('api/customers/lookup', ['phone' => $typed], lookupSignIn())->assertOk()->assertExactJson(['data' => null]);
})->with(['0779999999', '077123', '0712223344']);

it('needs a phone', function (): void {
    $this->postJson('api/customers/lookup', [], lookupSignIn())->assertUnprocessable()->assertJsonValidationErrors('phone');
});

it('needs someone signed in on the terminal', function (): void {
    lookupSignIn();

    $this->postJson('api/customers/lookup', ['phone' => '0771234567'])->assertUnauthorized();
});

it('is only for the order screen roles', function (): void {
    $this->postJson('api/customers/lookup', ['phone' => '0771234567'], lookupSignIn('reception'))->assertForbidden();
});

it('limits each terminal to 30 lookups a minute', function (): void {
    $headers = lookupSignIn();
    foreach (range(1, 30) as $i) {
        $this->postJson('api/customers/lookup', ['phone' => '07700000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)], $headers)->assertOk();
    }

    $this->postJson('api/customers/lookup', ['phone' => '0771234567'], $headers)->assertTooManyRequests();
});

it('limits each person to 200 lookups an hour, on any terminal', function (): void {
    $user = User::factory()->create(['pin' => '1234']);
    $headers = lookupSignIn(user: $user);
    // 200 already used today on other terminals.
    RateLimiter::increment('customer-lookup:staff:'.$user->id, 3600, CustomerLookupController::PER_PERSON_PER_HOUR);

    $this->postJson('api/customers/lookup', ['phone' => '0771234567'], $headers)->assertTooManyRequests();
});

it('never puts the phone number in the address', function (): void {
    $this->getJson('api/customers/lookup?phone=0771234567', lookupSignIn())->assertMethodNotAllowed();
});
