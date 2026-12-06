<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\ResetSetting;
use App\Core\Settings\Actions\UpdateSetting;
use App\Core\Settings\SettingsRepository;

beforeEach(function (): void {
    $this->terminal = Terminal::factory()->create();
    $this->outlet = $this->terminal->outlet;
    $this->settings = app(SettingsRepository::class);
    $this->update = app(UpdateSetting::class);
});

it('returns the prototype value when nothing is stored', function (string $key, mixed $expected): void {
    $resolved = $this->settings->for($this->terminal);

    expect($resolved->get($key))->toBe($expected)
        ->and($resolved->source($key))->toBeNull();
})->with([
    'cashier discount limit 10%' => ['discounts.cashier_limit_percent', '10.00'],
    'opening float 10,000' => ['cashup.opening_float_default', '10000.00'],
    'float quick amounts' => ['cashup.float_quick_amounts', ['5000.00', '10000.00', '15000.00', '20000.00']],
    'notes and coins' => ['cashup.denominations', ['5000.00', '2000.00', '1000.00', '500.00', '100.00', '50.00', '20.00', '10.00', '5.00', '2.00', '1.00']],
    'undo 6 s' => ['orders.undo_seconds', 6],
    'stay after Send' => ['orders.after_send', 'stay'],
    'stay after Print bill' => ['orders.after_bill', 'stay'],
    'clear after payment' => ['orders.after_payment', 'clear'],
    'two decimals' => ['money.decimals', 2],
    'half up rounding' => ['money.rounding_mode', 'half_up'],
    'no cash rounding' => ['money.cash_rounding.enabled', false],
    'VAT added on top' => ['tax.prices_include_tax', false],
    'VAT on service' => ['tax.service_charge_taxable', true],
    'currency LKR' => ['locale.currency_code', 'LKR'],
    'receipt footer' => ['receipts.footer', 'Thank you. Come again!'],
    '4-digit PIN' => ['security.pin_length', 4],
    'touch screen' => ['device.input_mode', 'touch'],
    'version check every 5 min' => ['device.version_check_minutes', 5],
]);

it('keeps a setting cleared at an outlet empty there instead of inheriting', function (): void {
    $key = 'business.logo_emblem';
    $this->update->handle($key, 'branding/logo-emblem.png', SettingScope::Global);

    $this->update->handle($key, null, SettingScope::Outlet, $this->outlet->id);

    expect($this->settings->for($this->terminal)->get($key))->toBeNull()
        ->and($this->settings->for($this->terminal)->source($key))->toBe(SettingScope::Outlet)
        ->and($this->settings->for()->get($key))->toBe('branding/logo-emblem.png');
});

it('resolves terminal over outlet over installation', function (): void {
    $key = 'orders.after_send';

    $this->update->handle($key, 'clear', SettingScope::Global);
    expect($this->settings->for($this->terminal)->get($key))->toBe('clear')
        ->and($this->settings->for($this->terminal)->source($key))->toBe(SettingScope::Global);

    $this->update->handle($key, 'tables', SettingScope::Outlet, $this->outlet->id);
    expect($this->settings->for($this->terminal)->get($key))->toBe('tables')
        ->and($this->settings->for($this->terminal)->source($key))->toBe(SettingScope::Outlet);

    $this->update->handle($key, 'stay', SettingScope::Terminal, $this->terminal->id);
    expect($this->settings->for($this->terminal)->get($key))->toBe('stay')
        ->and($this->settings->for($this->terminal)->source($key))->toBe(SettingScope::Terminal);
});

it('does not let one terminal\'s value leak to another terminal of the same outlet', function (): void {
    $other = Terminal::factory()->for($this->outlet)->create();

    $this->update->handle('device.theme', 'dark', SettingScope::Terminal, $this->terminal->id);

    expect($this->settings->for($this->terminal)->get('device.theme'))->toBe('dark')
        ->and($this->settings->for($other)->get('device.theme'))->toBe('system');
});

it('does not let one outlet\'s value leak to another outlet', function (): void {
    $otherOutlet = Outlet::factory()->create();

    $this->update->handle('discounts.cashier_limit_percent', '15', SettingScope::Outlet, $this->outlet->id);

    expect($this->settings->for($this->outlet)->get('discounts.cashier_limit_percent'))->toBe('15.00')
        ->and($this->settings->for($otherOutlet)->get('discounts.cashier_limit_percent'))->toBe('10.00');
});

it('serves the new value at once after a change, even though values are cached', function (): void {
    expect($this->settings->for($this->terminal)->int('orders.undo_seconds'))->toBe(6);

    $this->update->handle('orders.undo_seconds', 10, SettingScope::Outlet, $this->outlet->id);

    expect($this->settings->for($this->terminal)->int('orders.undo_seconds'))->toBe(10);
});

it('falls back to the level above after Reset to inherited', function (): void {
    $this->update->handle('orders.undo_seconds', 8, SettingScope::Global);
    $this->update->handle('orders.undo_seconds', 10, SettingScope::Outlet, $this->outlet->id);

    app(ResetSetting::class)->handle('orders.undo_seconds', SettingScope::Outlet, $this->outlet->id);

    expect($this->settings->for($this->terminal)->int('orders.undo_seconds'))->toBe(8)
        ->and($this->settings->for($this->terminal)->source('orders.undo_seconds'))->toBe(SettingScope::Global);
});

it('sends terminals only settings marked for the POS', function (): void {
    $values = $this->settings->for($this->terminal)->forTerminals();

    expect($values)->toHaveKeys(['orders.after_send', 'security.pin_length', 'business.name'])
        ->not->toHaveKey('security.pin_max_attempts')
        ->not->toHaveKey('privacy.unsaved_details_days');
});
