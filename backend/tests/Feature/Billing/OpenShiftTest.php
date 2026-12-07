<?php

use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Billing\Enums\ShiftStatus;
use App\Modules\Billing\Models\Shift;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

/** @return array{0: Terminal, 1: User, 2: array<string, string>} terminal, person and the headers of a signed-in request */
function shiftSignIn(string $role = 'cashier', array $terminal = []): array
{
    (new RolesAndPermissionsSeeder)->run();
    $pos = Terminal::factory()->create($terminal);
    Sanctum::actingAs($pos);

    $user = User::factory()->create(['pin' => '1234', 'short_name' => 'Nimali']);
    $user->assignRole($role);
    $user->outlets()->attach($pos->outlet_id);
    $session = test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->json('data.session');

    return [$pos, $user, ['X-Staff-Session' => $session]];
}

function openShift(array $headers, string $float = '10000'): TestResponse
{
    return test()->postJson('api/shifts', ['opening_float' => $float], $headers + ['Idempotency-Key' => (string) Str::ulid()]);
}

it('opens a shift with the opening float and logs it', function (): void {
    [$pos, $user, $headers] = shiftSignIn();

    openShift($headers, '10000')
        ->assertCreated()
        ->assertJsonPath('data.opening_float', '10000.00')
        ->assertJsonPath('data.opened_by.short', 'Nimali')
        ->assertJsonPath('data.status', 'open');

    expect(Shift::query()->sole())
        ->terminal_id->toBe($pos->id)
        ->outlet_id->toBe($pos->outlet_id)
        ->opened_by->toBe($user->id)
        ->status->toBe(ShiftStatus::Open);
    expect(Activity::query()->where('log_name', 'shifts')->where('event', 'opened')->exists())->toBeTrue();
});

it('shows the open shift on the sign-in screen, and asks the next person for no float', function (): void {
    [$pos, , $headers] = shiftSignIn();
    openShift($headers)->assertCreated();

    $this->getJson('api/auth/staff')
        ->assertJsonPath('data.terminal_shift.opened_by', 'Nimali')
        ->assertJsonPath('data.staff.0.on_shift_since', fn (?string $since): bool => $since !== null);

    $next = User::factory()->create(['pin' => '2222']);
    $next->assignRole('cashier');
    $next->outlets()->attach($pos->outlet_id);
    $this->postJson('api/auth/pin', ['user_id' => $next->id, 'pin' => '2222'])
        ->assertJsonPath('data.needs_shift', false)
        ->assertJsonPath('data.shift.opened_by.short', 'Nimali');
});

it('refuses a second open shift on the same terminal', function (): void {
    [, , $headers] = shiftSignIn();
    openShift($headers)->assertCreated();

    openShift($headers)
        ->assertUnprocessable()
        ->assertJsonPath('errors.opening_float.0', 'A shift is already open on this terminal.');
    expect(Shift::query()->count())->toBe(1);
});

it('refuses a terminal without a cash drawer', function (): void {
    [, , $headers] = shiftSignIn(terminal: ['has_cash_drawer' => false]);

    openShift($headers)
        ->assertUnprocessable()
        ->assertJsonPath('errors.opening_float.0', 'This terminal has no cash drawer.');
});

it('is only for roles with a cash drawer', function (): void {
    [, , $headers] = shiftSignIn('waiter');

    openShift($headers)->assertForbidden();
});

it('needs someone signed in', function (): void {
    shiftSignIn();

    openShift([])->assertUnauthorized();
});

it('takes the float as a decimal string above 0, up to 7 digits', function (string $float, bool $ok): void {
    [, , $headers] = shiftSignIn();

    $response = openShift($headers, $float);

    $ok ? $response->assertCreated() : $response->assertUnprocessable()->assertJsonPath('errors.opening_float.0', 'Enter the opening float.');
})->with([
    ['10000', true],
    ['9999999.50', true],
    ['0', false],
    ['0.00', false],
    ['10000000', false],
    ['-5', false],
    ['1e4', false],
]);

it('answers a repeated request with the first result', function (): void {
    [, , $headers] = shiftSignIn();
    $headers['Idempotency-Key'] = (string) Str::ulid();

    $first = $this->postJson('api/shifts', ['opening_float' => '5000'], $headers)->assertCreated();
    $this->postJson('api/shifts', ['opening_float' => '5000'], $headers)->assertCreated()->assertJsonPath('data.id', $first->json('data.id'));
    expect(Shift::query()->count())->toBe(1);
});
