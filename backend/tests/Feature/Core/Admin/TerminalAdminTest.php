<?php

use App\Core\Enums\SettingScope;
use App\Core\Filament\Resources\Terminals\Pages\ManageTerminals;
use App\Core\Licensing\Licence;
use App\Core\Licensing\LicenceCheck;
use App\Core\Licensing\LicenceState;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Core\Settings\Actions\UpdateSetting;
use App\Core\Settings\Events\SettingsChanged;
use App\Core\Terminals\Actions\GeneratePairingCode;
use App\Core\Terminals\Actions\IssueDeviceToken;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

function installWithLicenceFor(int $terminals): void
{
    app()->instance(Modules::class, new Modules(
        flags: (array) config('pos.modules'),
        licence: new LicenceCheck(LicenceState::Valid, new Licence(
            installationId: 'INST-1',
            client: 'Test hotel',
            edition: 'hotel',
            modules: ['Tables', 'Rooms', 'Kds'],
            terminals: $terminals,
            supportUntil: null,
            issuedAt: CarbonImmutable::now(),
        )),
        allowUnlicensed: false,
    ));
}

it('adds a terminal', function (): void {
    signInAs('admin');
    $outlet = Outlet::factory()->create();

    Livewire::test(ManageTerminals::class)
        ->callAction('create', data: [
            'code' => 'pos-02',
            'name' => 'bar counter',
            'kind' => 'pos',
            'outlet_id' => $outlet->id,
            'bill_prefix' => 'b03',
            'ticket_prefix' => 'p2',
        ])
        ->assertHasNoFormErrors();

    expect(Terminal::query()->where('code', 'POS-02')->sole())
        ->bill_prefix->toBe('B03')
        ->ticket_prefix->toBe('P2')
        ->is_active->toBeTrue();
});

it('refuses a terminal over the number the licence allows', function (): void {
    signInAs('admin');
    installWithLicenceFor(1);
    $existing = Terminal::factory()->create(['code' => 'POS-01', 'bill_prefix' => 'B01', 'ticket_prefix' => 'P1']);

    Livewire::test(ManageTerminals::class)
        ->callAction('create', data: [
            'code' => 'POS-09',
            'name' => 'spare',
            'kind' => 'pos',
            'outlet_id' => $existing->outlet_id,
            'bill_prefix' => 'B09',
            'ticket_prefix' => 'P9',
        ])
        ->assertNotified('The licence allows 1 active terminal. Switch another one off, or ask your IT company for more.');

    expect(Terminal::query()->count())->toBe(1);
});

it('allows an inactive terminal over the licence count', function (): void {
    signInAs('admin');
    installWithLicenceFor(1);
    $existing = Terminal::factory()->create(['code' => 'POS-01', 'bill_prefix' => 'B01', 'ticket_prefix' => 'P1']);

    Livewire::test(ManageTerminals::class)
        ->callAction('create', data: [
            'code' => 'POS-09',
            'name' => 'spare',
            'kind' => 'pos',
            'outlet_id' => $existing->outlet_id,
            'bill_prefix' => 'B09',
            'ticket_prefix' => 'P9',
            'is_active' => false,
        ])
        ->assertHasNoFormErrors();

    expect(Terminal::query()->count())->toBe(2);
});

it('fixes the bill prefix once the terminal has printed a receipt', function (): void {
    signInAs('admin');
    $terminal = Terminal::factory()->create(['bill_prefix' => 'B01']);
    app(TakeNumber::class)->handle(DocumentType::Receipt, $terminal);

    Livewire::test(ManageTerminals::class)
        ->mountAction(TestAction::make('edit')->table($terminal))
        ->assertFormFieldDisabled('bill_prefix');
});

it('moves an unused receipt sequence to the new bill prefix', function (): void {
    signInAs('admin');
    $terminal = Terminal::factory()->create(['bill_prefix' => 'B01']);

    Livewire::test(ManageTerminals::class)
        ->callAction(TestAction::make('edit')->table($terminal), data: ['bill_prefix' => 'B07'])
        ->assertHasNoFormErrors();

    expect(app(TakeNumber::class)->handle(DocumentType::Receipt, $terminal->refresh()))->toBe('B07-000001');
});

it('tells a terminal moved to another outlet to reload its settings', function (): void {
    Event::fake([SettingsChanged::class]);
    signInAs('admin');
    $terminal = Terminal::factory()->create(['settings_version' => 3]);
    $oldOutletId = $terminal->outlet_id;
    $newOutlet = Outlet::factory()->create();

    Livewire::test(ManageTerminals::class)
        ->callAction(TestAction::make('edit')->table($terminal), data: ['outlet_id' => $newOutlet->id])
        ->assertHasNoFormErrors();

    expect($terminal->refresh()->outlet_id)->toBe($newOutlet->id)
        ->and($terminal->settings_version)->toBeNull();
    Event::assertDispatched(SettingsChanged::class, fn (SettingsChanged $event): bool => $event->outletId === $oldOutletId);
});

it('makes a pairing code and shows it once', function (): void {
    signInAs('admin');
    $terminal = Terminal::factory()->create(['code' => 'POS-01']);

    Livewire::test(ManageTerminals::class)
        ->callAction(TestAction::make('pair')->table($terminal))
        ->assertNotified();

    expect($terminal->refresh()->pairing_code_hash)->not->toBeNull()
        ->and($terminal->pairing_code_expires_at->isFuture())->toBeTrue();
});

it('unpairs a terminal so its device stops working at once', function (): void {
    signInAs('admin');
    $terminal = Terminal::factory()->create(['paired_at' => now()]);
    $token = IssueDeviceToken::for($terminal, 'Counter PC');
    app(GeneratePairingCode::class)->handle($terminal);

    Livewire::test(ManageTerminals::class)
        ->callAction(TestAction::make('unpair')->table($terminal))
        ->assertNotified("{$terminal->code} is unpaired.");

    expect($terminal->refresh()->tokens()->count())->toBe(0)
        ->and($terminal->paired_at)->toBeNull()
        ->and($terminal->pairing_code_hash)->toBeNull();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('api/terminal/config')->assertUnauthorized();
});

it('shows whether each terminal has the latest settings', function (): void {
    signInAs('admin');
    $current = Terminal::factory()->create(['settings_version' => 0]);
    $behind = Terminal::factory()->create(['outlet_id' => $current->outlet_id, 'settings_version' => 0]);
    $never = Terminal::factory()->create(['outlet_id' => $current->outlet_id]);
    app(UpdateSetting::class)->handle('orders.after_send', 'clear', SettingScope::Terminal, $current->id);
    $current->forceFill(['settings_version' => 1])->save();

    Livewire::test(ManageTerminals::class)
        ->assertTableColumnStateSet('settings_version', 'Up to date', $current)
        ->assertTableColumnStateSet('settings_version', 'Behind', $behind)
        ->assertTableColumnStateSet('settings_version', 'Never loaded', $never);
});

it('filters terminals by when they were last seen', function (): void {
    signInAs('admin');
    $online = Terminal::factory()->create(['last_seen_at' => now()->subMinute()]);
    $earlier = Terminal::factory()->create(['last_seen_at' => now()->subDays(2)]);
    $never = Terminal::factory()->create(['last_seen_at' => null]);

    Livewire::test(ManageTerminals::class)
        ->filterTable('last_seen', 'online')
        ->assertCanSeeTableRecords([$online])
        ->assertCanNotSeeTableRecords([$earlier, $never])
        ->filterTable('last_seen', 'not_today')
        ->assertCanSeeTableRecords([$earlier])
        ->assertCanNotSeeTableRecords([$online, $never])
        ->filterTable('last_seen', 'never')
        ->assertCanSeeTableRecords([$never])
        ->assertCanNotSeeTableRecords([$online, $earlier]);
});
