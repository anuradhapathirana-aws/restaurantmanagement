<?php

use App\Core\Enums\SettingScope;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Auth\Actions\SaveStaffMember;
use App\Modules\Auth\Filament\Resources\Staff\Pages\ManageStaff;
use App\Modules\Auth\Models\StaffSession;
use App\Modules\Auth\StaffSessionEnd;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/** @return array<string, mixed> */
function staffForm(Outlet $outlet, array $overrides = []): array
{
    return [
        'name' => 'Nimali Perera',
        'short_name' => 'Nimali',
        'role' => 'cashier',
        'pin' => '1111',
        'outlet_ids' => [$outlet->id],
        'is_active' => true,
        ...$overrides,
    ];
}

function staffAt(Outlet $outlet, string $role, string $pin, array $attributes = []): User
{
    $user = User::factory()->create(['pin' => $pin, ...$attributes]);
    $user->assignRole($role);
    $user->outlets()->attach($outlet);

    return $user;
}

beforeEach(function (): void {
    $this->outlet = Outlet::factory()->create();
});

it('adds a cashier with a hashed PIN, no email and an unusable password', function (): void {
    signInAs('admin');

    Livewire::test(ManageStaff::class)
        ->callAction('create', data: staffForm($this->outlet))
        ->assertHasNoFormErrors();

    $user = User::query()->where('name', 'Nimali Perera')->sole();
    expect($user->hasRole('cashier'))->toBeTrue()
        ->and($user->email)->toBeNull()
        ->and(Hash::check('1111', $user->getRawOriginal('pin')))->toBeTrue()
        ->and($user->getRawOriginal('pin_lookup'))->toBe(User::pinLookup('1111'))
        ->and($user->pin_length)->toBe(4)
        ->and($user->outlets->modelKeys())->toBe([$this->outlet->id])
        ->and($user->default_outlet_id)->toBe($this->outlet->id)
        ->and($user->canAccessPanel(filament()->getPanel('admin')))->toBeFalse();
});

it('needs an email and a password for a manager, who signs in to the admin panel', function (): void {
    signInAs('admin');

    Livewire::test(ManageStaff::class)
        ->callAction('create', data: staffForm($this->outlet, ['role' => 'manager']))
        ->assertHasFormErrors(['email' => 'required', 'password' => 'required']);
});

it('refuses a PIN that is not the PIN length', function (): void {
    signInAs('admin');
    app(UpdateSetting::class)->handle('security.pin_length', 6, SettingScope::Global);

    Livewire::test(ManageStaff::class)
        ->callAction('create', data: staffForm($this->outlet, ['pin' => '1234']))
        ->assertHasFormErrors(['pin']);
});

it('refuses a PIN another active staff member at the same outlet uses', function (): void {
    signInAs('admin');
    staffAt($this->outlet, 'manager', '1111');

    Livewire::test(ManageStaff::class)
        ->callAction('create', data: staffForm($this->outlet))
        ->assertNotified(SaveStaffMember::PIN_TAKEN);

    expect(User::query()->where('name', 'Nimali Perera')->exists())->toBeFalse();
});

it('allows the same PIN at another outlet, or when the other person is switched off', function (): void {
    signInAs('admin');
    staffAt(Outlet::factory()->create(), 'cashier', '1111');
    staffAt($this->outlet, 'cashier', '1111', ['is_active' => false]);

    Livewire::test(ManageStaff::class)
        ->callAction('create', data: staffForm($this->outlet))
        ->assertHasNoFormErrors();
});

it('checks the stored PIN when only the outlets change', function (): void {
    $by = signInAs('admin');
    $other = Outlet::factory()->create();
    staffAt($other, 'cashier', '1111');
    $user = staffAt($this->outlet, 'cashier', '1111');

    expect(fn () => app(SaveStaffMember::class)->handle($user, staffForm($this->outlet, ['pin' => null, 'outlet_ids' => [$this->outlet->id, $other->id]]), $by))
        ->toThrow(ValidationException::class, SaveStaffMember::PIN_TAKEN);
});

it('keeps the PIN when it is left empty on edit', function (): void {
    signInAs('admin');
    $user = staffAt($this->outlet, 'cashier', '1111');
    $hash = $user->getRawOriginal('pin');

    Livewire::test(ManageStaff::class)
        ->callAction(TestAction::make('edit')->table($user), data: ['short_name' => 'Nim', 'pin' => ''])
        ->assertHasNoFormErrors();

    expect($user->fresh())->short_name->toBe('Nim')->getRawOriginal('pin')->toBe($hash);
});

it('signs the person out of the POS when they are switched off, and logs it without the PIN', function (): void {
    signInAs('admin');
    $user = staffAt($this->outlet, 'cashier', '1111');
    $session = StaffSession::query()->create([
        'terminal_id' => Terminal::factory()->create(['outlet_id' => $this->outlet->id])->id,
        'user_id' => $user->id,
        'token_hash' => str_repeat('a', 64),
        'started_at' => now(),
    ]);

    Livewire::test(ManageStaff::class)
        ->callAction(TestAction::make('edit')->table($user), data: ['is_active' => false, 'pin' => '2222'])
        ->assertHasNoFormErrors();

    expect($session->fresh())->end_reason->toBe(StaffSessionEnd::Admin);
    $log = Activity::query()->where('log_name', 'staff')->where('event', 'updated')->sole();
    expect($log->properties->get('pin_changed'))->toBeTrue()
        ->and(json_encode($log->properties))->not->toContain('2222')->not->toContain('$2y$');
});

function openSession(User $user, Outlet $outlet): StaffSession
{
    return StaffSession::query()->create([
        'terminal_id' => Terminal::factory()->create(['outlet_id' => $outlet->id])->id,
        'user_id' => $user->id,
        'token_hash' => str_repeat('a', 64),
        'started_at' => now(),
    ]);
}

it('signs the person out of the POS when their PIN, role or outlets change', function (array $change): void {
    $by = signInAs('admin');
    $user = staffAt($this->outlet, 'cashier', '1111');
    $session = openSession($user, $this->outlet);
    $change = array_map(fn ($value) => $value === 'other-outlet' ? [Outlet::factory()->create()->id] : $value, $change);

    app(SaveStaffMember::class)->handle($user, staffForm($this->outlet, ['pin' => null, ...$change]), $by);

    expect($session->fresh())->end_reason->toBe(StaffSessionEnd::Admin);
})->with([
    'PIN' => [['pin' => '2222']],
    'role' => [['role' => 'waiter']],
    'outlets' => [['outlet_ids' => 'other-outlet']],
]);

it('keeps the POS session when only the name or phone changes', function (): void {
    $by = signInAs('admin');
    $user = staffAt($this->outlet, 'cashier', '1111');
    $session = openSession($user, $this->outlet);

    app(SaveStaffMember::class)->handle($user, staffForm($this->outlet, ['pin' => null, 'short_name' => 'Nim', 'phone' => '0771234567']), $by);

    expect($session->fresh())->ended_at->toBeNull();
});

it('logs each "PIN taken" refusal and stops an admin who keeps trying PINs', function (): void {
    $by = signInAs('admin');
    staffAt($this->outlet, 'manager', '1111');
    $try = fn () => app(SaveStaffMember::class)->handle(null, staffForm($this->outlet), $by);

    foreach (range(1, SaveStaffMember::PIN_CLASH_LIMIT) as $ignored) {
        expect($try)->toThrow(ValidationException::class, SaveStaffMember::PIN_TAKEN);
    }
    expect($try)->toThrow(ValidationException::class, 'Too many PINs already in use. Try again in 15 minutes.')
        ->and(Activity::query()->where('event', 'pin-taken')->count())->toBe(SaveStaffMember::PIN_CLASH_LIMIT);
});

it('can still edit and switch off someone whose role belongs to a module that is off', function (): void {
    app()->instance(Modules::class, new Modules(flags: ['Rooms' => false] + (array) config('pos.modules'), licence: app(Modules::class)->licence(), allowUnlicensed: true));
    signInAs('admin');
    $user = staffAt($this->outlet, 'reception', '4444');

    Livewire::test(ManageStaff::class)
        ->callAction(TestAction::make('edit')->table($user), data: ['is_active' => false])
        ->assertHasNoFormErrors();

    expect($user->fresh())->is_active->toBeFalse();
});

it('saves only a photo from the staff photos folder', function (string $path): void {
    $by = signInAs('admin');

    expect(fn () => app(SaveStaffMember::class)->handle(null, staffForm($this->outlet, ['photo_path' => $path]), $by))
        ->toThrow(ValidationException::class, 'Upload the photo again.');
})->with(['another private file' => 'exports/staff.csv', 'a path out of the folder' => 'staff-photos/../exports/staff.csv']);

describe('managers', function (): void {
    it('can open Admin → Staff, but a cashier cannot', function (): void {
        signInAs('manager');
        $this->get('/admin/staff')->assertOk();

        signInAs('cashier');
        $this->get('/admin/staff')->assertForbidden();
    });

    it('cannot give the admin role or edit an admin', function (): void {
        $manager = signInAs('manager');
        $admin = staffAt($this->outlet, 'admin', '9999');

        Livewire::test(ManageStaff::class)
            ->assertActionHidden(TestAction::make('edit')->table($admin));

        expect(fn () => app(SaveStaffMember::class)->handle(null, staffForm($this->outlet, ['role' => 'admin', 'email' => 'x@y.z', 'password' => 'secret123']), $manager))
            ->toThrow(ValidationException::class, 'Only an admin can give or change the admin role.');
    });
});
