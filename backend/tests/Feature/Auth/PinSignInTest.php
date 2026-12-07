<?php

use App\Core\Enums\SettingScope;
use App\Core\Licensing\Modules;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Auth\Models\StaffSession;
use App\Modules\Auth\StaffSessionEnd;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/** A staff member who may sign in on the terminal's outlet. */
function posStaff(Terminal $terminal, string $role = 'cashier', string $pin = '1234', array $attributes = []): User
{
    $user = User::factory()->create(['pin' => $pin, ...$attributes]);
    $user->assignRole($role);
    $user->outlets()->attach($terminal->outlet_id);

    return $user;
}

function pinTerminal(array $attributes = []): Terminal
{
    (new RolesAndPermissionsSeeder)->run();
    $terminal = Terminal::factory()->create($attributes);
    Sanctum::actingAs($terminal);

    return $terminal;
}

beforeEach(function (): void {
    $this->terminal = pinTerminal();
});

describe('the staff list', function (): void {
    it('shows active staff with a PIN at this outlet, cashiers first as in the prototype', function (): void {
        posStaff($this->terminal, 'manager', '5555', ['name' => 'Ruwan Silva']);
        posStaff($this->terminal, 'waiter', '3333', ['name' => 'Kasun Jayawardena']);
        posStaff($this->terminal, 'cashier', '1111', ['name' => 'Nimali Perera', 'short_name' => 'Nimali']);
        posStaff($this->terminal, 'reception', '4444', ['name' => 'Sachini Gunawardena']);

        $this->getJson('api/auth/staff')
            ->assertOk()
            ->assertJsonPath('data.staff.*.name', ['Nimali Perera', 'Kasun Jayawardena', 'Sachini Gunawardena', 'Ruwan Silva'])
            ->assertJsonPath('data.staff.0.short', 'Nimali')
            ->assertJsonPath('data.staff.0.role_label', 'Cashier')
            ->assertJsonPath('data.staff.2.role_label', 'Receptionist')
            ->assertJsonPath('data.terminal_shift', null);
    });

    it('leaves out staff who are switched off, have no PIN, work elsewhere, or use the kitchen screens', function (): void {
        posStaff($this->terminal, 'cashier', '1111', ['name' => 'Shown']);
        posStaff($this->terminal, 'cashier', '2222', ['name' => 'Off', 'is_active' => false]);
        posStaff($this->terminal, 'cashier', '', ['name' => 'No PIN']);
        posStaff($this->terminal, 'kitchen', '3333', ['name' => 'Cook']);
        posStaff($this->terminal, 'admin', '4444', ['name' => 'Admin only']);
        $elsewhere = User::factory()->create(['name' => 'Other outlet', 'pin' => '5555']);
        $elsewhere->assignRole('cashier');

        $this->getJson('api/auth/staff')->assertJsonPath('data.staff.*.name', ['Shown']);
    });

    it('hides the receptionist when Rooms is off', function (): void {
        app()->instance(Modules::class, new Modules(flags: ['Rooms' => false] + (array) config('pos.modules'), licence: app(Modules::class)->licence(), allowUnlicensed: true));
        posStaff($this->terminal, 'reception', '4444');

        $this->getJson('api/auth/staff')->assertJsonCount(0, 'data.staff');
    });

    it('gives each photo a signed link that only works unchanged', function (): void {
        Storage::fake('local');
        Storage::disk('local')->put('staff-photos/n.jpg', 'jpeg bytes');
        posStaff($this->terminal, attributes: ['photo_path' => 'staff-photos/n.jpg']);

        $url = $this->getJson('api/auth/staff')->json('data.staff.0.photo_url');

        expect($url)->toStartWith('/api/auth/staff/');
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'max-age=86400, private');
        $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
    });
});

describe('PIN sign-in', function (): void {
    it('signs in with the right PIN and keeps only a hash of the session secret', function (): void {
        $user = posStaff($this->terminal);

        $response = $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])
            ->assertCreated()
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', 'cashier')
            ->assertJsonPath('data.needs_shift', true);

        expect($response->json('data.user.permissions'))->toContain('pos.use', 'orders.pay', 'drawer.open')->not->toContain('approvals.grant');

        [$id, $secret] = explode('|', $response->json('data.session'));
        $session = StaffSession::query()->findOrFail($id);
        expect($session->token_hash)->toBe(hash('sha256', $secret))->not->toContain($secret)
            ->and($session->terminal_id)->toBe($this->terminal->id);
    });

    it('answers a wrong PIN with the prototype message', function (): void {
        $user = posStaff($this->terminal);

        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '9999'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.pin.0', 'That PIN is not right. Try again.');

        expect(StaffSession::query()->count())->toBe(0);
    });

    it('locks the person out after too many wrong PINs, and lets them in after the lockout', function (): void {
        $user = posStaff($this->terminal);
        $other = posStaff($this->terminal, pin: '2222');

        foreach (range(1, 4) as $try) {
            $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '9999'])->assertUnprocessable();
        }
        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '9999'])
            ->assertStatus(423)
            ->assertJsonPath('errors.pin.0', 'Too many wrong PINs. Try again in 5 minutes, or ask a manager.');

        // Even the right PIN waits, but someone else can still sign in.
        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->assertStatus(423);
        $this->postJson('api/auth/pin', ['user_id' => $other->id, 'pin' => '2222'])->assertCreated();

        $this->travel(5)->minutes();
        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->assertCreated();
    });

    it('follows the lockout settings', function (): void {
        app(UpdateSetting::class)->handle('security.pin_max_attempts', 3, SettingScope::Global);
        app(UpdateSetting::class)->handle('security.pin_lockout_minutes', 1, SettingScope::Global);
        $user = posStaff($this->terminal);

        foreach (range(1, 2) as $try) {
            $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '9999'])->assertUnprocessable();
        }
        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '9999'])
            ->assertStatus(423)
            ->assertJsonPath('errors.pin.0', 'Too many wrong PINs. Try again in 1 minute, or ask a manager.');
    });

    it('refuses people who may not sign in here, without saying why', function (string $case): void {
        $user = match ($case) {
            'switched off' => posStaff($this->terminal, attributes: ['is_active' => false]),
            'other outlet' => tap(User::factory()->create(['pin' => '1234']))->assignRole('cashier'),
            'kitchen' => posStaff($this->terminal, 'kitchen'),
        };

        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.pin.0', 'That PIN is not right. Try again.');
    })->with(['switched off', 'other outlet', 'kitchen']);

    it('ends the previous person\'s session on this terminal', function (): void {
        $first = posStaff($this->terminal);
        $second = posStaff($this->terminal, 'waiter', '2222');

        $old = $this->postJson('api/auth/pin', ['user_id' => $first->id, 'pin' => '1234'])->json('data.session');
        $this->postJson('api/auth/pin', ['user_id' => $second->id, 'pin' => '2222'])->assertCreated();

        expect(StaffSession::query()->findOrFail(explode('|', $old)[0]))
            ->ended_at->not->toBeNull()
            ->end_reason->toBe(StaffSessionEnd::Replaced);
        $this->postJson('api/auth/lock', [], ['X-Staff-Session' => $old])->assertUnauthorized();
    });

    it('sends a waiter straight in: no cash drawer rights, no shift step', function (): void {
        $user = posStaff($this->terminal, 'waiter');

        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])
            ->assertJsonPath('data.needs_shift', false);
    });

    it('needs no shift on a terminal without a cash drawer', function (): void {
        $tablet = pinTerminal(['has_cash_drawer' => false]);
        $user = posStaff($tablet);

        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])
            ->assertJsonPath('data.needs_shift', false);
    });

    it('is limited to 30 tries a minute per terminal', function (): void {
        $user = posStaff($this->terminal);
        app(UpdateSetting::class)->handle('security.pin_max_attempts', 20, SettingScope::Global);
        $others = collect(range(1, 2))->map(fn () => posStaff($this->terminal, pin: '2222'));

        foreach (range(1, 30) as $try) {
            $this->postJson('api/auth/pin', ['user_id' => $others[$try % 2]->id, 'pin' => '9999']);
        }

        $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->assertTooManyRequests();
    });
});

describe('the staff session', function (): void {
    function signedIn(Terminal $terminal, string $role = 'cashier'): string
    {
        $user = posStaff($terminal, $role);

        return test()->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->json('data.session');
    }

    it('ends on Lock', function (): void {
        $session = signedIn($this->terminal);

        $this->postJson('api/auth/lock', [], ['X-Staff-Session' => $session])->assertNoContent();

        expect(StaffSession::query()->sole())->end_reason->toBe(StaffSessionEnd::Lock);
        $this->postJson('api/auth/lock', [], ['X-Staff-Session' => $session])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Sign in again.')
            ->assertJsonPath('code', 'staff_session');
    });

    it('is refused without the header, with a wrong secret, or from another terminal', function (): void {
        $session = signedIn($this->terminal);
        [$id] = explode('|', $session);

        $this->postJson('api/auth/lock')->assertUnauthorized();
        $this->postJson('api/auth/lock', [], ['X-Staff-Session' => "{$id}|wrong"])->assertUnauthorized();

        pinTerminal();
        $this->postJson('api/auth/lock', [], ['X-Staff-Session' => $session])->assertUnauthorized();
    });

    it('expires after pos.auth.session_max_hours', function (): void {
        $session = signedIn($this->terminal);

        $this->travel(16)->hours();
        $this->travel(1)->minutes();

        $this->postJson('api/auth/lock', [], ['X-Staff-Session' => $session])->assertUnauthorized();
        expect(StaffSession::query()->sole())->end_reason->toBe(StaffSessionEnd::Expired);
    });

    it('stops working when the person is switched off', function (): void {
        $session = signedIn($this->terminal);
        StaffSession::query()->sole()->user->forceFill(['is_active' => false])->save();

        $this->postJson('api/auth/lock', [], ['X-Staff-Session' => $session])->assertUnauthorized();
    });
});
