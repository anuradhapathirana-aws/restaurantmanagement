<?php

use App\Core\Settings\Events\SettingsChanged;
use App\Modules\Billing\Actions\SaveReason;
use App\Modules\Billing\Enums\ReasonContext;
use App\Modules\Billing\Filament\Resources\Reasons\Pages\ManageReasons;
use App\Modules\Billing\Models\Reason;
use Database\Seeders\CoreSeeder;
use Database\Seeders\ReasonSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, ReasonSeeder::class]);
    $this->admin = signInAs('admin');
});

it('adds a reason, logs it and tells the terminals to reload their chips', function (): void {
    Event::fake([SettingsChanged::class]);

    $reason = app(SaveReason::class)->handle(null, ['context' => 'discount', 'label' => ' Birthday offer ', 'sort' => 5], $this->admin);

    expect($reason->only(['context', 'label', 'is_active']))->toBe(['context' => ReasonContext::Discount, 'label' => 'Birthday offer', 'is_active' => true])
        ->and(Activity::query()->where('log_name', 'billing')->latest('id')->first()->description)->toBe('Reason "Birthday offer" added');
    Event::assertDispatched(SettingsChanged::class);
});

it('refuses the same reason twice in one dialog, but allows it in another', function (): void {
    expect(fn () => app(SaveReason::class)->handle(null, ['context' => 'void_line', 'label' => 'Out of stock'], $this->admin))
        ->toThrow(ValidationException::class, 'This dialog already has this reason.');

    expect(app(SaveReason::class)->handle(null, ['context' => 'void_order', 'label' => 'Out of stock'], $this->admin)->exists)->toBeTrue();
});

it('adds and switches off reasons from Admin → Reasons', function (): void {
    $staffMeal = Reason::query()->where('label', 'Staff meal')->sole();

    Livewire::test(ManageReasons::class)
        ->assertCanSeeTableRecords(Reason::query()->orderBy('context')->orderBy('sort')->limit(10)->get())
        ->callAction('create', data: ['context' => 'discount', 'label' => 'Birthday offer', 'sort' => 5, 'is_active' => true])
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('edit')->table($staffMeal), data: ['is_active' => false])
        ->assertHasNoFormErrors();

    expect(Reason::query()->where('label', 'Birthday offer')->exists())->toBeTrue()
        ->and($staffMeal->refresh()->is_active)->toBeFalse();
});

it('lets a manager but not a cashier manage reasons', function (): void {
    signInAs('manager');
    $this->get('/admin/reasons')->assertOk();

    signInAs('cashier');
    $this->get('/admin/reasons')->assertForbidden();
});
