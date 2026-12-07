<?php

use App\Core\Enums\OrderType;
use App\Core\Enums\SettingScope;
use App\Core\Licensing\Modules;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Core\Terminals\Actions\GeneratePairingCode;
use App\Core\Terminals\Actions\PairTerminal;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

function withOrderTypes(Terminal $terminal): Terminal
{
    foreach (OrderType::cases() as $sort => $type) {
        $terminal->outlet->orderTypes()->create([
            'order_type' => $type,
            'service_charge_rate' => in_array($type, [OrderType::DineIn, OrderType::Buffet, OrderType::RoomService], true) ? '10.00' : '0.00',
            'sort' => $sort,
        ]);
    }

    return $terminal;
}

describe('pairing', function (): void {
    it('gives the device a token once for a valid code', function (): void {
        $terminal = Terminal::factory()->create();
        $code = app(GeneratePairingCode::class)->handle($terminal);

        $response = $this->postJson('api/terminal/pair', ['code' => $code, 'device_name' => 'Counter PC'])
            ->assertCreated()
            ->assertJsonPath('data.terminal.code', $terminal->code);

        $this->withToken($response->json('data.token'))->getJson('api/terminal/config')->assertOk();

        $this->postJson('api/terminal/pair', ['code' => $code, 'device_name' => 'Counter PC'])->assertUnprocessable();
    });

    it('rejects an expired code', function (): void {
        $code = app(GeneratePairingCode::class)->handle(Terminal::factory()->create());

        $this->travel(11)->minutes();

        $this->postJson('api/terminal/pair', ['code' => $code, 'device_name' => 'Counter PC'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    });

    it('stops the old device working when the terminal is paired again', function (): void {
        $terminal = Terminal::factory()->create();
        $old = $this->postJson('api/terminal/pair', ['code' => app(GeneratePairingCode::class)->handle($terminal), 'device_name' => 'Old PC'])->json('data.token');
        $this->postJson('api/terminal/pair', ['code' => app(GeneratePairingCode::class)->handle($terminal), 'device_name' => 'New PC'])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson('api/terminal/config')->assertUnauthorized();
    });

    it('never stores the code itself', function (): void {
        $terminal = Terminal::factory()->create();
        $code = app(GeneratePairingCode::class)->handle($terminal);

        expect($terminal->fresh()->pairing_code_hash)->not->toContain($code)->toHaveLength(64);
    });

    it('returns 429 after 5 tries a minute', function (): void {
        foreach (range(1, 5) as $try) {
            $this->postJson('api/terminal/pair', ['code' => '000000', 'device_name' => 'PC'])->assertUnprocessable();
        }

        $this->postJson('api/terminal/pair', ['code' => '000000', 'device_name' => 'PC'])->assertTooManyRequests();
    });

    it('slows guessing from many addresses too, after 30 tries a minute in all', function (): void {
        foreach (range(1, 30) as $try) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$try}"])
                ->postJson('api/terminal/pair', ['code' => '000000', 'device_name' => 'PC'])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->postJson('api/terminal/pair', ['code' => '000000', 'device_name' => 'PC'])->assertTooManyRequests();
    });

    it('cancels every outstanding code after too many wrong codes', function (): void {
        $terminal = Terminal::factory()->create();
        $code = app(GeneratePairingCode::class)->handle($terminal);
        $wrong = $code === '000000' ? '000001' : '000000';

        foreach (range(1, PairTerminal::MAX_WRONG_CODES) as $try) {
            expect(fn () => app(PairTerminal::class)->handle($wrong, 'PC'))->toThrow(ValidationException::class);
        }

        expect($terminal->fresh()->pairing_code_hash)->toBeNull()
            ->and(fn () => app(PairTerminal::class)->handle($code, 'PC'))->toThrow(ValidationException::class);
    });
});

describe('config', function (): void {
    it('returns 401 without a device token', function (): void {
        $this->getJson('api/terminal/config')->assertUnauthorized();
    });

    it('returns 401 for a terminal that was switched off', function (): void {
        Sanctum::actingAs(Terminal::factory()->inactive()->create());

        $this->getJson('api/terminal/config')->assertUnauthorized();
    });

    it('returns 401 for a staff user token, which is not a terminal', function (): void {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('api/terminal/config')->assertUnauthorized();
    });

    it('returns the terminal, its outlet\'s order types, modules and settings', function (): void {
        $terminal = withOrderTypes(Terminal::factory()->create(['code' => 'POS-01', 'bill_prefix' => 'B01', 'ticket_prefix' => 'P1']));
        Sanctum::actingAs($terminal);

        $this->getJson('api/terminal/config')
            ->assertOk()
            ->assertJsonPath('data.terminal.code', 'POS-01')
            ->assertJsonPath('data.terminal.ticket_prefix', 'P1')
            ->assertJsonPath('data.outlet.order_types.0.type', 'dine_in')
            ->assertJsonPath('data.outlet.order_types.0.service_charge_rate', '10.00')
            ->assertJsonPath('data.outlet.order_types.2.service_charge_rate', '0.00')
            ->assertJsonPath('data.installation.modules.tables', true)
            ->assertJsonPath('data.settings.values', fn (array $values): bool => $values['orders.after_payment'] === 'clear'
                && ! array_key_exists('security.pin_max_attempts', $values));

        expect($terminal->fresh()->last_seen_at)->not->toBeNull();
    });

    it('sends the sign-in photo with the branding, or null when none is set', function (): void {
        Sanctum::actingAs(Terminal::factory()->create());

        $this->getJson('api/terminal/config')->assertJsonPath('data.branding.login_background_url', null);

        app(UpdateSetting::class)->handle('business.login_background', 'branding/login-rooms.jpg', SettingScope::Global);

        $this->getJson('api/terminal/config')
            ->assertJsonPath('data.branding.login_background_url', fn (string $url): bool => str_ends_with($url, '/storage/branding/login-rooms.jpg'));
    });

    it('tells the terminal where to connect for live updates, without the secret', function (): void {
        config([
            'broadcasting.connections.reverb.key' => 'pos-key',
            'broadcasting.connections.reverb.secret' => 'never-sent',
            'broadcasting.connections.reverb.options.host' => 'pos-server.lan',
            'broadcasting.connections.reverb.options.port' => '8080',
            'broadcasting.connections.reverb.options.scheme' => 'http',
        ]);
        Sanctum::actingAs(Terminal::factory()->create());

        $response = $this->getJson('api/terminal/config')
            ->assertOk()
            ->assertJsonPath('data.realtime', ['key' => 'pos-key', 'host' => 'pos-server.lan', 'port' => 8080, 'scheme' => 'http']);

        expect($response->getContent())->not->toContain('never-sent');
    });

    it('hides the Room service tab when the Rooms module is off', function (): void {
        config(['pos.modules.Rooms' => false]);
        app()->forgetInstance(Modules::class);
        Sanctum::actingAs(withOrderTypes(Terminal::factory()->create()));

        $types = $this->getJson('api/terminal/config')->assertOk()->json('data.outlet.order_types.*.type');

        expect($types)->not->toContain('room_service')->toHaveCount(7);
        $this->getJson('api/terminal/config')->assertJsonPath('data.installation.modules.rooms', false);
    });
});

describe('settings', function (): void {
    it('returns 304 when the terminal already has the current version', function (): void {
        $terminal = Terminal::factory()->create();
        app(UpdateSetting::class)->handle('orders.after_send', 'clear', SettingScope::Terminal, $terminal->id);
        Sanctum::actingAs($terminal);

        $version = $this->getJson('api/terminal/settings')->assertOk()->json('data.version');

        expect($version)->toBe(1);
        $this->getJson("api/terminal/settings?since={$version}")->assertStatus(304);
        $values = $this->getJson('api/terminal/settings?since=0')->assertOk()->json('data.values');
        expect($values['orders.after_send'])->toBe('clear');
    });

    it('sends the settings again when the terminal holds the same version from another outlet', function (): void {
        $terminal = Terminal::factory()->create();
        app(UpdateSetting::class)->handle('orders.after_send', 'clear', SettingScope::Terminal, $terminal->id);
        Sanctum::actingAs($terminal);
        $version = $this->getJson('api/terminal/settings')->assertOk()->json('data.version');

        $this->getJson("api/terminal/settings?since={$version}&outlet={$terminal->outlet_id}")->assertStatus(304);
        $this->getJson("api/terminal/settings?since={$version}&outlet=01ANOTHEROUTLET00000000000")
            ->assertOk()
            ->assertJsonPath('data.values', fn (array $values): bool => $values['orders.after_send'] === 'clear');
    });

    it('records the settings version the terminal now holds', function (): void {
        $terminal = Terminal::factory()->create();
        app(UpdateSetting::class)->handle('orders.after_send', 'clear', SettingScope::Terminal, $terminal->id);
        Sanctum::actingAs($terminal);

        expect($terminal->settings_version)->toBeNull();

        $this->getJson('api/terminal/config')->assertOk();
        expect($terminal->refresh()->settings_version)->toBe(1);

        app(UpdateSetting::class)->handle('orders.after_send', 'tables', SettingScope::Terminal, $terminal->id);
        $this->getJson('api/terminal/settings?since=1')->assertOk();
        expect($terminal->refresh()->settings_version)->toBe(2);
    });
});
