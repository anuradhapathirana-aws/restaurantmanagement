<?php

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Filament\Resources\ScheduledChanges\Pages\ListScheduledChanges;
use App\Core\Models\Outlet;
use App\Core\Scheduling\Actions\ApplyScheduledChange;
use App\Core\Scheduling\Actions\ScheduleSettingChange;
use App\Core\Scheduling\Jobs\ApplyScheduledChanges;
use App\Core\Settings\SettingsRepository;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

it('applies a scheduled change now', function (): void {
    $admin = signInAs('admin');
    $change = app(ScheduleSettingChange::class)->handle('orders.undo_seconds', 9, now()->addDay(), $admin);

    Livewire::test(ListScheduledChanges::class)
        ->callAction(TestAction::make('apply_now')->table($change))
        ->assertNotified('Change applied.');

    expect($change->refresh()->status)->toBe(ScheduledChangeStatus::Applied)
        ->and(app(SettingsRepository::class)->for()->int('orders.undo_seconds'))->toBe(9);
});

it('cancels a scheduled change so it is never applied', function (): void {
    $admin = signInAs('admin');
    $change = app(ScheduleSettingChange::class)->handle('orders.undo_seconds', 9, now()->addDay(), $admin);

    Livewire::test(ListScheduledChanges::class)
        ->callAction(TestAction::make('cancel')->table($change))
        ->assertNotified('Change cancelled.');

    expect($change->refresh()->status)->toBe(ScheduledChangeStatus::Cancelled);

    $this->travel(2)->days();
    (new ApplyScheduledChanges)->handle(app(ApplyScheduledChange::class));

    expect(app(SettingsRepository::class)->for()->int('orders.undo_seconds'))->toBe(6);
});

it('offers Apply now and Cancel only on pending changes', function (): void {
    $admin = signInAs('admin');
    $change = app(ScheduleSettingChange::class)->handle('orders.undo_seconds', 9, now()->addDay(), $admin);
    $change->forceFill(['status' => ScheduledChangeStatus::Applied])->save();

    Livewire::test(ListScheduledChanges::class)
        ->filterTable('status', ScheduledChangeStatus::Applied->value)
        ->assertActionHidden(TestAction::make('apply_now')->table($change))
        ->assertActionHidden(TestAction::make('cancel')->table($change));
});

it('filters scheduled changes by level and settings group', function (): void {
    $admin = signInAs('admin');
    $outlet = Outlet::factory()->create();
    $installation = app(ScheduleSettingChange::class)->handle('orders.undo_seconds', 9, now()->addDay(), $admin);
    $forOutlet = app(ScheduleSettingChange::class)->handle('orders.undo_seconds', 8, now()->addDay(), $admin, SettingScope::Outlet, $outlet->getKey());
    $tax = app(ScheduleSettingChange::class)->handle('tax.service_charge_taxable', false, now()->addDay(), $admin);

    Livewire::test(ListScheduledChanges::class)
        ->filterTable('scope', SettingScope::Outlet->value)
        ->assertCanSeeTableRecords([$forOutlet])
        ->assertCanNotSeeTableRecords([$installation, $tax])
        ->resetTableFilters()
        ->filterTable('group', 'tax')
        ->assertCanSeeTableRecords([$tax])
        ->assertCanNotSeeTableRecords([$installation, $forOutlet]);
});

it('filters scheduled changes by the day they apply', function (): void {
    $admin = signInAs('admin');
    $tomorrow = app(ScheduleSettingChange::class)->handle('orders.undo_seconds', 9, now()->addDay(), $admin);
    $nextWeek = app(ScheduleSettingChange::class)->handle('orders.undo_seconds', 8, now()->addWeek(), $admin);

    Livewire::test(ListScheduledChanges::class)
        ->filterTable('apply_at', ['from' => now()->addDays(3)->toDateString()])
        ->assertCanSeeTableRecords([$nextWeek])
        ->assertCanNotSeeTableRecords([$tomorrow]);
});
