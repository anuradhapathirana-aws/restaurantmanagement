<?php

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Filament\Pages\PosSettings;
use App\Core\Models\Outlet;
use App\Core\Models\ScheduledChange;
use App\Core\Models\Setting;
use App\Core\Models\Terminal;
use App\Core\Settings\Actions\UpdateSetting;
use App\Core\Settings\SettingsRepository;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

function storedSettings(): array
{
    return Setting::query()->get()
        ->mapWithKeys(fn (Setting $s): array => ["{$s->scope->value}:{$s->group}.{$s->key}" => $s->value])
        ->all();
}

describe('saving', function (): void {
    it('stores only the value that changed, at the installation level', function (): void {
        signInAs('admin');

        Livewire::test(PosSettings::class)
            ->fillForm(['discounts__cashier_limit_percent' => '15'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Saved 1 change. The terminals reload them now.');

        expect(storedSettings())->toBe(['global:discounts.cashier_limit_percent' => '15.00']);
    });

    it('keeps a single space as the thousand separator', function (): void {
        signInAs('admin');

        Livewire::test(PosSettings::class)
            ->fillForm(['locale__thousand_separator' => ' '])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(app(SettingsRepository::class)->for()->string('locale.thousand_separator'))->toBe(' ');

        Livewire::test(PosSettings::class)
            ->fillForm(['locale__thousand_separator' => ''])
            ->call('save')
            ->assertHasFormErrors(['locale__thousand_separator']);
    });

    it('stores nothing when nothing changed, so inherited values stay inherited', function (): void {
        signInAs('admin');

        Livewire::test(PosSettings::class)
            ->call('save')
            ->assertNotified('Nothing changed.');

        expect(Setting::query()->count())->toBe(0);
    });

    it('saves at one outlet without touching the installation value', function (): void {
        signInAs('admin');
        $outlet = Outlet::factory()->create();

        Livewire::test(PosSettings::class)
            ->fillForm(['scope' => 'outlet', 'outlet_id' => $outlet->id], 'targetForm')
            ->fillForm(['orders__after_send' => 'tables'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect(storedSettings())->toBe(['outlet:orders.after_send' => 'tables'])
            ->and(app(SettingsRepository::class)->for()->get('orders.after_send'))->toBe('stay')
            ->and(app(SettingsRepository::class)->for($outlet)->get('orders.after_send'))->toBe('tables');
    });

    it('shows the server\'s range check on the field', function (): void {
        signInAs('admin');

        Livewire::test(PosSettings::class)
            ->fillForm(['discounts__cashier_limit_percent' => '150'])
            ->call('save')
            ->assertHasErrors(['data.discounts__cashier_limit_percent']);

        expect(Setting::query()->count())->toBe(0);
    });

    it('saves none of the changes when one of them is refused', function (): void {
        signInAs('admin');

        Livewire::test(PosSettings::class)
            ->fillForm([
                'orders__undo_seconds' => 10,
                'discounts__cashier_limit_percent' => '150',
            ])
            ->call('save')
            ->assertHasErrors(['data.discounts__cashier_limit_percent']);

        expect(Setting::query()->count())->toBe(0);
    });

    it('schedules the change instead with Apply from', function (): void {
        $admin = signInAs('admin');
        $when = now()->addDay()->setTime(6, 0);

        Livewire::test(PosSettings::class)
            ->fillForm(['apply_at' => $when->format('Y-m-d H:i:s')], 'targetForm')
            ->fillForm(['discounts__cashier_limit_percent' => '12.5'])
            ->call('save')
            ->assertHasNoFormErrors();

        $change = ScheduledChange::query()->sole();
        expect(Setting::query()->count())->toBe(0)
            ->and($change->payload)->toMatchArray(['key' => 'discounts.cashier_limit_percent', 'value' => '12.50', 'scope' => 'global'])
            ->and($change->apply_at->format('Y-m-d H:i'))->toBe($when->format('Y-m-d H:i'))
            ->and($change->status)->toBe(ScheduledChangeStatus::Pending)
            ->and($change->created_by)->toBe($admin->id);
    });
});

describe('inheritance', function (): void {
    it('says where a value comes from', function (): void {
        signInAs('admin');
        $terminal = Terminal::factory()->create();
        app(UpdateSetting::class)->handle('orders.after_send', 'clear', SettingScope::Outlet, $terminal->outlet_id);

        Livewire::test(PosSettings::class)
            ->fillForm(['scope' => 'terminal', 'terminal_id' => $terminal->id], 'targetForm')
            ->assertSchemaStateSet(['orders__after_send' => 'clear', 'orders__after_bill' => 'stay'])
            ->assertSee('Inherited from Outlet')
            ->assertSee('Default');
    });

    it('resets a value to the inherited one', function (): void {
        signInAs('admin');
        $outlet = Outlet::factory()->create();
        app(UpdateSetting::class)->handle('orders.after_send', 'tables', SettingScope::Outlet, $outlet->id);

        Livewire::test(PosSettings::class)
            ->fillForm(['scope' => 'outlet', 'outlet_id' => $outlet->id], 'targetForm')
            ->callAction(TestAction::make('reset')->schemaComponent('orders__after_send', schema: 'form'))
            ->assertNotified('After Send reset to inherited.')
            ->assertSchemaStateSet(['orders__after_send' => 'stay']);

        expect(Setting::query()->count())->toBe(0);
    });

    it('hides fields that the chosen level does not allow', function (): void {
        signInAs('admin');
        $outlet = Outlet::factory()->create();

        Livewire::test(PosSettings::class)
            ->assertFormFieldVisible('money__decimals')
            ->assertFormFieldHidden('receipts__footer')
            ->fillForm(['scope' => 'outlet', 'outlet_id' => $outlet->id], 'targetForm')
            ->assertFormFieldHidden('money__decimals')
            ->assertFormFieldVisible('receipts__footer');
    });
});

describe('managers', function (): void {
    it('can\'t change installation-level settings, even by sending the value', function (): void {
        signInAs('manager');

        Livewire::test(PosSettings::class)
            ->fillForm(['scope' => 'global'], 'targetForm')
            ->assertFormFieldDisabled('orders__undo_seconds')
            ->set('data.orders__undo_seconds', 12)
            ->call('save');

        expect(Setting::query()->count())->toBe(0);
    });

    it('change manager-editable groups at their outlet, but no other group', function (): void {
        signInAs('manager');
        $outlet = Outlet::factory()->create();

        Livewire::test(PosSettings::class)
            ->fillForm(['scope' => 'outlet', 'outlet_id' => $outlet->id], 'targetForm')
            ->assertFormFieldDisabled('discounts__cashier_limit_percent')
            ->fillForm(['orders__undo_seconds' => 8])
            ->set('data.discounts__cashier_limit_percent', '50')
            ->call('save')
            ->assertHasNoFormErrors();

        expect(storedSettings())->toBe(['outlet:orders.undo_seconds' => 8]);
    });
});
