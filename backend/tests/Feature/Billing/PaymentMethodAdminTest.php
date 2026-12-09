<?php

use App\Core\Settings\Events\SettingsChanged;
use App\Modules\Billing\Actions\SavePaymentMethod;
use App\Modules\Billing\Enums\PaymentMethodKind;
use App\Modules\Billing\Filament\Resources\PaymentMethods\Pages\ManagePaymentMethods;
use App\Modules\Billing\Models\PaymentMethod;
use Database\Seeders\CoreSeeder;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, PaymentMethodSeeder::class]);
    $this->admin = signInAs('admin');
});

it('seeds the prototype methods once, with change and the drawer for cash only', function (): void {
    $this->seed(PaymentMethodSeeder::class);

    expect(PaymentMethod::query()->orderBy('sort')->pluck('name')->all())
        ->toBe(['Cash', 'Visa', 'Mastercard', 'AMEX', 'Bank transfer', 'Cheque', 'Voucher', 'Charge to room'])
        ->and(PaymentMethod::query()->where('allows_change', true)->pluck('code')->all())->toBe(['cash'])
        ->and(PaymentMethod::query()->where('opens_drawer', true)->pluck('code')->all())->toBe(['cash']);
});

it('adds a method, logs it and tells the terminals to reload their chips', function (): void {
    Event::fake([SettingsChanged::class]);

    $method = app(SavePaymentMethod::class)->handle(null, ['code' => 'FriMi', 'name' => ' FriMi ', 'kind' => 'card', 'reference_label' => 'ignored', 'sort' => 9], $this->admin);

    expect($method->only(['code', 'name', 'kind', 'reference_label', 'allows_change', 'opens_drawer']))
        ->toBe(['code' => 'frimi', 'name' => 'FriMi', 'kind' => PaymentMethodKind::Card, 'reference_label' => null, 'allows_change' => false, 'opens_drawer' => false])
        ->and(Activity::query()->where('log_name', 'billing')->latest('id')->first()->description)->toBe('Payment method "FriMi" added');
    Event::assertDispatched(SettingsChanged::class);
});

it('refuses a code or a name that is taken, and never changes a code', function (): void {
    expect(fn () => app(SavePaymentMethod::class)->handle(null, ['code' => 'visa', 'name' => 'Visa 2', 'kind' => 'card'], $this->admin))
        ->toThrow(ValidationException::class, 'Another payment method has this code.')
        ->and(fn () => app(SavePaymentMethod::class)->handle(null, ['code' => 'visa2', 'name' => 'Visa', 'kind' => 'card'], $this->admin))
        ->toThrow(ValidationException::class, 'Another payment method has this name.');

    $amex = PaymentMethod::query()->where('code', 'amex')->sole();
    app(SavePaymentMethod::class)->handle($amex, ['code' => 'other', 'name' => 'American Express', 'kind' => 'card'], $this->admin);

    expect($amex->refresh()->only(['code', 'name']))->toBe(['code' => 'amex', 'name' => 'American Express']);
});

it('adds and switches off methods from Admin → Payment methods', function (): void {
    $voucher = PaymentMethod::query()->where('code', 'voucher')->sole();

    Livewire::test(ManagePaymentMethods::class)
        ->assertCanSeeTableRecords(PaymentMethod::query()->orderBy('sort')->limit(8)->get())
        ->callAction('create', data: ['code' => 'gift', 'name' => 'Gift card', 'kind' => 'voucher', 'reference_label' => 'Gift card number', 'sort' => 9, 'is_active' => true])
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('edit')->table($voucher), data: ['is_active' => false])
        ->assertHasNoFormErrors();

    expect(PaymentMethod::query()->where('code', 'gift')->value('reference_label'))->toBe('Gift card number')
        ->and($voucher->refresh()->is_active)->toBeFalse();
});

it('lets a manager but not a cashier manage payment methods', function (): void {
    signInAs('manager');
    $this->get('/admin/payment-methods')->assertOk();

    signInAs('cashier');
    $this->get('/admin/payment-methods')->assertForbidden();
});
