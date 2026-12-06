<?php

use App\Core\Enums\OrderType;
use App\Core\Enums\PrinterConnection;
use App\Core\Licensing\Modules;
use App\Core\Models\OutletOrderType;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

function useModules(array $flags): void
{
    config(['pos.modules' => [...config('pos.modules'), ...$flags]]);
    app()->forgetInstance(Modules::class);
}

it('seeds the Hotel edition with the front desk and Room service', function (): void {
    $this->seed(CoreSeeder::class);

    expect(Terminal::query()->pluck('code')->all())->toEqualCanonicalizing(['POS-01', 'FD-01'])
        ->and(OutletOrderType::query()->where('order_type', OrderType::RoomService)->value('is_enabled'))->toBeTrue()
        ->and(OutletOrderType::query()->where('service_charge_rate', '10.00')->count())->toBe(3)
        ->and(Printer::query()->where('host', '192.168.1.51')->value('name'))->toBe('Kitchen printer')
        ->and(app(SettingsRepository::class)->for()->string('business.name'))->toBe('Lavinia Bay Beach Hotel');
});

it('continues numbers from the prototype\'s samples', function (): void {
    $this->seed(CoreSeeder::class);
    $pos = Terminal::query()->where('code', 'POS-01')->firstOrFail();

    expect(app(TakeNumber::class)->handle(DocumentType::Order))->toBe('A-0119')
        ->and(app(TakeNumber::class)->handle(DocumentType::Receipt, $pos))->toBe('B01-001087')
        ->and(app(TakeNumber::class)->handle(DocumentType::Advance))->toBe('ADV-000231');
});

it('seeds no front desk and no Room service without the Rooms module', function (): void {
    useModules(['Rooms' => false]);

    $this->seed(CoreSeeder::class);

    expect(Terminal::query()->pluck('code')->all())->toBe(['POS-01'])
        ->and(OutletOrderType::query()->where('order_type', OrderType::RoomService)->value('is_enabled'))->toBeFalse();
});

it('seeds one Windows counter printer for POS Lite', function (): void {
    useModules(['Tables' => false, 'Rooms' => false, 'Kds' => false]);

    $this->seed(CoreSeeder::class);

    expect(Printer::query()->count())->toBe(1)
        ->and(Printer::query()->first()->connection)->toBe(PrinterConnection::Windows);
});

it('can run twice without duplicating anything', function (): void {
    $this->seed(CoreSeeder::class);
    $this->seed(CoreSeeder::class);

    expect(Terminal::query()->count())->toBe(2)
        ->and(OutletOrderType::query()->count())->toBe(8);
});

it('gives admin every permission and managers only settings and terminals', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);

    $admin = User::factory()->create()->assignRole('admin');
    $manager = User::factory()->create()->assignRole('manager');
    $cashier = User::factory()->create()->assignRole('cashier');

    expect($admin->can('printers.manage'))->toBeTrue()
        ->and($manager->can('settings.manage'))->toBeTrue()
        ->and($manager->can('terminals.manage'))->toBeTrue()
        ->and($manager->can('printers.manage'))->toBeFalse()
        ->and($cashier->can('settings.manage'))->toBeFalse();
});
