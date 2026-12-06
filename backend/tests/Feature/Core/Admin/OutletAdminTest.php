<?php

use App\Core\Catalog\CatalogVersions;
use App\Core\Enums\CatalogKind;
use App\Core\Enums\OrderType;
use App\Core\Filament\Resources\Outlets\Pages\CreateOutlet;
use App\Core\Filament\Resources\Outlets\Pages\EditOutlet;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Core\Outlets\Actions\AddOrderTypes;
use App\Core\Settings\Events\SettingsChanged;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/** The outlet edit form, and the repeater key of the order-type row with this label. */
function editOutletRow(Outlet $outlet, string $label): array
{
    $form = Livewire::test(EditOutlet::class, ['record' => $outlet->getKey()]);
    $key = collect($form->get('data.order_types'))->search(fn (array $row): bool => $row['label'] === $label);

    return [$form, $key];
}

it('gives a new outlet every order type, with the prototype\'s service charge', function (): void {
    signInAs('admin');

    Livewire::test(CreateOutlet::class)
        ->fillForm(['name' => 'Pool bar', 'code' => 'pool', 'kind' => 'bar'])
        ->call('create')
        ->assertHasNoFormErrors();

    $outlet = Outlet::query()->where('code', 'POOL')->sole();
    $rates = $outlet->orderTypes->mapWithKeys(fn ($type): array => [$type->order_type->value => $type->service_charge_rate]);

    expect($rates)->toHaveCount(8)
        ->and($rates['dine_in'])->toBe('10.00')
        ->and($rates['takeaway'])->toBe('0.00');
});

it('saves a service charge with Save changes, audits it and tells the outlet\'s terminals', function (): void {
    $admin = signInAs('admin');
    $outlet = Outlet::factory()->create();
    app(AddOrderTypes::class)->handle($outlet);
    Event::fake([SettingsChanged::class]);

    /** @var Testable $form */
    [$form, $key] = editOutletRow($outlet, 'Dine-in');
    $form->set("data.order_types.{$key}.service_charge_rate", '12.5')
        ->call('save')
        ->assertHasNoFormErrors();

    $dineIn = $outlet->orderTypes()->where('order_type', OrderType::DineIn)->sole();
    expect($dineIn->service_charge_rate)->toBe('12.50');

    $log = Activity::query()->where('log_name', 'outlets')->where('description', 'Dine-in changed')->sole();
    expect($log->causer_id)->toBe($admin->id)
        ->and($log->properties['old'])->toMatchArray(['service_charge_rate' => '10.00'])
        ->and($log->properties['new'])->toMatchArray(['service_charge_rate' => '12.50'])
        ->and(app(CatalogVersions::class)->version($outlet->id, CatalogKind::Settings))->toBeGreaterThan(0);
    Event::assertDispatched(SettingsChanged::class);
});

it('audits only the order types that changed', function (): void {
    signInAs('admin');
    $outlet = Outlet::factory()->create();
    app(AddOrderTypes::class)->handle($outlet);

    [$form, $key] = editOutletRow($outlet, 'Takeaway');
    $form->set("data.order_types.{$key}.is_enabled", false)->call('save')->assertHasNoFormErrors();

    expect(Activity::query()->where('log_name', 'outlets')->where('description', 'like', '% changed')->pluck('description')->all())
        ->toBe(['Takeaway changed']);
});

it('refuses a service charge over 100% or with more than 2 decimals, and saves nothing', function (string $rate, string $message): void {
    signInAs('admin');
    $outlet = Outlet::factory()->create();
    app(AddOrderTypes::class)->handle($outlet);

    [$form, $key] = editOutletRow($outlet, 'Dine-in');
    $form->set("data.order_types.{$key}.service_charge_rate", $rate)
        ->call('save')
        ->assertHasFormErrors(["order_types.{$key}.service_charge_rate"]);

    expect($outlet->orderTypes()->where('order_type', OrderType::DineIn)->sole()->service_charge_rate)->toBe('10.00');
    if ($message !== '') {
        $form->assertSee($message);
    }
})->with([
    'over 100' => ['120', ''],
    'typed after 10.00' => ['10.005', 'Up to 2 decimals, e.g. 10 or 12.5.'],
]);

it('leaves Room service off the form when the Rooms module is off', function (): void {
    signInAs('admin');
    $outlet = Outlet::factory()->create();
    app(AddOrderTypes::class)->handle($outlet);
    config(['pos.modules.Rooms' => false]);
    app()->forgetInstance(Modules::class);

    $labels = collect(Livewire::test(EditOutlet::class, ['record' => $outlet->getKey()])->get('data.order_types'))->pluck('label');

    expect($labels)->toContain('Dine-in')->not->toContain('Room service');
});
