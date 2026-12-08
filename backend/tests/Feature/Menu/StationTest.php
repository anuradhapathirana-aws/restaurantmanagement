<?php

use App\Core\Enums\CatalogKind;
use App\Core\Models\CatalogVersion;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Modules\Kitchen\Enums\TicketKind;
use App\Modules\Kitchen\Enums\TicketStatus;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Menu\Actions\SaveStation;
use App\Modules\Menu\Filament\Resources\Stations\Pages\ManageStations;
use App\Modules\Menu\Models\Station;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class]);
    $this->outlet = Terminal::query()->where('code', 'POS-01')->value('outlet_id');
    $this->admin = signInAs('admin');
    $this->kitchen = Station::query()->where('code', 'kitchen')->sole();
});

/** @return array<string, mixed> */
function stationData(array $overrides = []): array
{
    return [
        'outlet_id' => test()->outlet,
        'code' => 'pastry',
        'name' => 'Pastry',
        'ticket_prefix' => 'pot',
        'ticket_title' => 'Pastry order ticket',
        'printer_id' => Printer::query()->where('name', 'Kitchen printer')->value('id'),
        'has_display' => true,
        'sort' => 2,
        'is_active' => true,
        ...$overrides,
    ];
}

it('adds a station, logs it and tells the terminals', function (): void {
    $version = CatalogVersion::query()->where('outlet_id', $this->outlet)->where('kind', CatalogKind::Menu)->value('version');

    $station = app(SaveStation::class)->handle(null, stationData(), $this->admin);

    expect($station->only(['code', 'ticket_prefix', 'ticket_title']))->toBe(['code' => 'pastry', 'ticket_prefix' => 'POT', 'ticket_title' => 'PASTRY ORDER TICKET'])
        ->and(CatalogVersion::query()->where('outlet_id', $this->outlet)->where('kind', CatalogKind::Menu)->value('version'))->toBe($version + 1)
        ->and(Activity::query()->where('log_name', 'menu')->latest('id')->first()->description)->toBe('Station Pastry added');
});

it('refuses a code or prefix another station has, a bad prefix, or another outlet\'s printer', function (array $data, string $message): void {
    expect(fn () => app(SaveStation::class)->handle(null, stationData($data), $this->admin))->toThrow(ValidationException::class, $message);
})->with([
    'code taken' => [['code' => 'bar'], 'Another station of this outlet has this code.'],
    'prefix taken' => [['ticket_prefix' => 'KOT'], 'Another station of this outlet prints KOT tickets.'],
    'bad prefix' => [['ticket_prefix' => 'K-1'], 'Use 2 to 6 capital letters: KOT, BOT.'],
    'bad code' => [['code' => 'Pastry room'], 'Use 2 to 20 small letters, numbers or _, starting with a letter: kitchen, bar, pastry.'],
    'other outlet\'s printer' => [['printer_id' => 'other'], 'Pick an active printer of this outlet.'],
]);

it('keeps the ticket prefix once the station has sent tickets', function (): void {
    $edit = fn (string $prefix) => app(SaveStation::class)->handle($this->kitchen, [...$this->kitchen->only(['outlet_id', 'code', 'name', 'ticket_title', 'printer_id']), 'ticket_prefix' => $prefix], $this->admin);
    $edit('KT');
    $edit('KOT');

    $order = Order::query()->create(['outlet_id' => $this->outlet, 'number' => 'A-0001', 'order_type' => 'takeaway', 'status' => OrderStatus::Open,
        'terminal_id' => Terminal::query()->where('code', 'POS-01')->value('id'), 'opened_by' => $this->admin->id]);
    KitchenTicket::query()->create(['outlet_id' => $this->outlet, 'station_id' => $this->kitchen->id, 'order_id' => $order->id, 'number' => 'KOT-0001',
        'kind' => TicketKind::Order, 'status' => TicketStatus::New, 'sent_by' => $this->admin->id, 'terminal_id' => $order->terminal_id, 'sent_at' => now()]);

    expect(fn () => $edit('KT'))->toThrow(ValidationException::class, 'This station has sent tickets, so its outlet and ticket prefix stay. Add a new station instead.');
});

it('adds and edits stations from Admin → Menu → Stations', function (): void {
    Livewire::test(ManageStations::class)
        ->assertCanSeeTableRecords(Station::all())
        ->callAction('create', data: stationData())
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('edit')->table($this->kitchen), data: ['printer_id' => null])
        ->assertHasNoFormErrors();

    expect(Station::query()->where('code', 'pastry')->exists())->toBeTrue()
        ->and($this->kitchen->fresh()->printer_id)->toBeNull();
});

it('lets a manager but not a cashier manage stations', function (): void {
    signInAs('manager');
    $this->get('/admin/stations')->assertOk();

    signInAs('cashier');
    $this->get('/admin/stations')->assertForbidden();
});
