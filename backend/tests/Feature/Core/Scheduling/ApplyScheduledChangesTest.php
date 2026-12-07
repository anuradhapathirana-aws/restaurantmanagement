<?php

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Models\Terminal;
use App\Core\Scheduling\Actions\ApplyScheduledChange;
use App\Core\Scheduling\Actions\CancelScheduledChange;
use App\Core\Scheduling\Actions\ScheduleSettingChange;
use App\Core\Scheduling\Jobs\ApplyScheduledChanges;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->schedule = app(ScheduleSettingChange::class);
});

it('applies a change at its time, not before', function (): void {
    $change = $this->schedule->handle('cashup.opening_float_default', '15000', now()->addHour(), $this->user);

    dispatch_sync(new ApplyScheduledChanges);
    expect(app(SettingsRepository::class)->for()->money('cashup.opening_float_default'))->toBe('10000.00')
        ->and($change->fresh()->status)->toBe(ScheduledChangeStatus::Pending);

    $this->travel(61)->minutes();
    dispatch_sync(new ApplyScheduledChanges);

    expect(app(SettingsRepository::class)->for()->money('cashup.opening_float_default'))->toBe('15000.00')
        ->and($change->fresh()->status)->toBe(ScheduledChangeStatus::Applied);
});

it('skips a cancelled change', function (): void {
    $change = $this->schedule->handle('orders.undo_seconds', 9, now()->addMinute(), $this->user);
    $change->update(['status' => ScheduledChangeStatus::Cancelled]);

    $this->travel(2)->minutes();
    dispatch_sync(new ApplyScheduledChanges);

    expect(app(SettingsRepository::class)->for()->int('orders.undo_seconds'))->toBe(6);
});

it('records why a change could not be applied', function (): void {
    $terminal = Terminal::factory()->create();
    $change = $this->schedule->handle('device.theme', 'dark', now()->addMinute(), $this->user, SettingScope::Terminal, $terminal->id);
    $terminal->forceDelete();

    $this->travel(2)->minutes();
    dispatch_sync(new ApplyScheduledChanges);

    expect($change->fresh()->status)->toBe(ScheduledChangeStatus::Failed)
        ->and($change->fresh()->last_error)->toContain('terminal');
});

it('rejects a time in the past and an invalid value when the change is saved', function (): void {
    expect(fn () => $this->schedule->handle('orders.undo_seconds', 9, now()->subMinute(), $this->user))->toThrow(ValidationException::class)
        ->and(fn () => $this->schedule->handle('orders.undo_seconds', 'nine', now()->addHour(), $this->user))->toThrow(ValidationException::class);
});

it('does not apply a change that was cancelled after it was read', function (): void {
    $change = $this->schedule->handle('orders.undo_seconds', 9, now()->addMinute(), $this->user);
    $stale = $change->fresh();
    app(CancelScheduledChange::class)->handle($change, $this->user);

    expect(app(ApplyScheduledChange::class)->handle($stale))->toBeFalse()
        ->and($stale->status)->toBe(ScheduledChangeStatus::Cancelled)
        ->and(app(SettingsRepository::class)->for()->int('orders.undo_seconds'))->toBe(6);
});

it('applies a change only once when Apply now and the job race', function (): void {
    $change = $this->schedule->handle('orders.undo_seconds', 9, now()->addMinute(), $this->user);
    $fromJob = $change->fresh();
    $fromButton = $change->fresh();

    expect(app(ApplyScheduledChange::class)->handle($fromButton))->toBeTrue()
        ->and(app(ApplyScheduledChange::class)->handle($fromJob))->toBeFalse()
        ->and($fromJob->status)->toBe(ScheduledChangeStatus::Applied);
});
