<?php

use App\Core\Enums\SettingScope;
use App\Core\Models\Outlet;
use App\Core\Models\Setting;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Core\Settings\Events\SettingsChanged;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->update = app(UpdateSetting::class);
    $this->outlet = Outlet::factory()->create();
});

it('rejects a scope the setting does not allow', function (string $key, SettingScope $scope): void {
    $ref = $scope === SettingScope::Terminal ? Terminal::factory()->for($this->outlet)->create()->id : $this->outlet->id;

    expect(fn () => $this->update->handle($key, 2, $scope, $ref))->toThrow(ValidationException::class);
    expect(Setting::query()->count())->toBe(0);
})->with([
    'decimals is installation-wide' => ['money.decimals', SettingScope::Outlet],
    'input mode is per terminal only' => ['device.input_mode', SettingScope::Outlet],
    'undo time has no terminal level' => ['orders.undo_seconds', SettingScope::Terminal],
]);

it('rejects a value that does not fit the setting', function (string $key, mixed $value): void {
    expect(fn () => $this->update->handle($key, $value))->toThrow(ValidationException::class);
})->with([
    'money with 3 decimals' => ['cashup.opening_float_default', '10000.005'],
    'money as a float' => ['cashup.opening_float_default', 10000.5],
    'negative money' => ['cashup.opening_float_default', '-1'],
    'percent above 100' => ['discounts.cashier_limit_percent', '100.01'],
    'int above the maximum' => ['money.decimals', 3],
    'int as text' => ['orders.undo_seconds', 'six'],
    'option not allowed' => ['orders.after_payment', 'stay'],
    'cash rounding step 3' => ['money.cash_rounding.step', 3],
    'time out of range' => ['business.business_day_cutoff', '24:00'],
    'bool as a string' => ['tax.prices_include_tax', 'yes'],
    'null where required' => ['receipts.footer', null],
    'list item not money' => ['cashup.float_quick_amounts', ['5000', 'lots']],
    'list that is a map' => ['cashup.float_quick_amounts', ['a' => '5000']],
]);

it('stores money as a 2-decimal string', function (): void {
    $setting = $this->update->handle('cashup.opening_float_default', '15000');

    expect($setting->fresh()->value)->toBe('15000.00');
});

it('rejects an outlet or terminal that does not exist', function (SettingScope $scope): void {
    expect(fn () => $this->update->handle('orders.after_send', 'clear', $scope, '01JZZZZZZZZZZZZZZZZZZZZZZZ'))
        ->toThrow(ValidationException::class);
})->with([SettingScope::Outlet, SettingScope::Terminal]);

it('tells only the changed outlet\'s terminals to reload', function (): void {
    $other = Outlet::factory()->create();
    Event::fake([SettingsChanged::class]);

    $this->update->handle('orders.undo_seconds', 9, SettingScope::Outlet, $this->outlet->id);

    Event::assertDispatchedTimes(SettingsChanged::class, 1);
    Event::assertDispatched(SettingsChanged::class, fn (SettingsChanged $e): bool => $e->outletId === $this->outlet->id
        && $e->version === 1
        && $e->broadcastOn()->name === "private-outlet.{$this->outlet->id}");
    Event::assertNotDispatched(SettingsChanged::class, fn (SettingsChanged $e): bool => $e->outletId === $other->id);
});

it('tells every outlet\'s terminals to reload after an installation-wide change', function (): void {
    $other = Outlet::factory()->create();
    Event::fake([SettingsChanged::class]);

    $this->update->handle('orders.undo_seconds', 9);

    Event::assertDispatched(SettingsChanged::class, fn (SettingsChanged $e): bool => $e->outletId === $this->outlet->id);
    Event::assertDispatched(SettingsChanged::class, fn (SettingsChanged $e): bool => $e->outletId === $other->id);
});

it('logs who changed a setting, with the old and new values', function (): void {
    $user = User::factory()->create();

    $this->update->handle('orders.undo_seconds', 9, by: $user);
    $this->update->handle('orders.undo_seconds', 12, by: $user);

    $entry = Activity::query()->where('log_name', 'settings')->latest('id')->first();
    expect($entry->causer_id)->toBe($user->id)
        ->and($entry->properties['key'])->toBe('orders.undo_seconds')
        ->and($entry->properties['old'])->toBe(9)
        ->and($entry->properties['new'])->toBe(12);
});
