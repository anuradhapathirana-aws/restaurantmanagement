<?php

use App\Modules\Tables\Actions\SaveDiningTable;
use App\Modules\Tables\Actions\SaveFloorSection;
use App\Modules\Tables\Enums\TableShape;
use App\Modules\Tables\Enums\TableStatus;
use App\Modules\Tables\Events\FloorChanged;
use App\Modules\Tables\Filament\Resources\DiningTables\Pages\ManageDiningTables;
use App\Modules\Tables\Filament\Resources\FloorSections\Pages\ManageFloorSections;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use Database\Seeders\CoreSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TableSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, TableSeeder::class]);
    $this->admin = signInAs('admin');
    $this->indoor = FloorSection::query()->where('name', 'Indoor')->sole();
});

/** @return array<string, mixed> */
function tableData(array $overrides = []): array
{
    return ['floor_section_id' => test()->indoor->id, 'code' => 't9', 'seats' => 4, 'shape' => 'round', 'sort' => 9, 'is_active' => true, ...$overrides];
}

it('seeds the prototype\'s floor: 3 sections, 18 tables with their styles', function (): void {
    expect(FloorSection::query()->orderBy('sort')->pluck('name')->all())->toBe(['Indoor', 'Terrace', 'Bar counter'])
        ->and(DiningTable::query()->count())->toBe(18)
        ->and(DiningTable::query()->where('code', 'T4')->sole()->only(['seats', 'shape']))->toBe(['seats' => 6, 'shape' => TableShape::UShape])
        ->and(DiningTable::query()->where('code', 'B1')->sole()->shape)->toBe(TableShape::Long);
});

it('adds a table, logs it and tells the terminals', function (): void {
    Event::fake([FloorChanged::class]);

    $table = app(SaveDiningTable::class)->handle(null, tableData(), $this->admin);

    expect($table->only(['code', 'seats', 'shape', 'outlet_id']))->toBe(['code' => 'T9', 'seats' => 4, 'shape' => TableShape::Round, 'outlet_id' => $this->indoor->outlet_id])
        ->and(Activity::query()->where('log_name', 'tables')->latest('id')->first()->description)->toBe('Table T9 added');
    Event::assertDispatched(FloorChanged::class);
});

it('refuses a taken code, bad seats or a bad code', function (array $data, string $message): void {
    expect(fn () => app(SaveDiningTable::class)->handle(null, tableData($data), $this->admin))->toThrow(ValidationException::class, $message);
})->with([
    'code taken' => [['code' => 'T1'], 'This outlet already has a table T1.'],
    'no seats' => [['seats' => 0], 'Enter 1 to 30 seats.'],
    'bad code' => [['code' => 'T 1'], 'Use up to 10 letters or numbers: T1, P5, B2.'],
]);

it('keeps a busy table and its section on', function (): void {
    $t1 = DiningTable::query()->where('code', 'T1')->sole();
    $t1->forceFill(['status' => TableStatus::Occupied])->save();

    expect(fn () => app(SaveDiningTable::class)->handle($t1, tableData(['code' => 'T1', 'is_active' => false]), $this->admin))
        ->toThrow(ValidationException::class, SaveDiningTable::BUSY)
        ->and(fn () => app(SaveFloorSection::class)->handle($this->indoor, ['outlet_id' => $this->indoor->outlet_id, 'name' => 'Indoor', 'is_active' => false], $this->admin))
        ->toThrow(ValidationException::class, SaveFloorSection::BUSY);
});

it('adds and edits sections and tables from Admin → Tables', function (): void {
    Livewire::test(ManageFloorSections::class)
        ->assertCanSeeTableRecords(FloorSection::all())
        ->callAction('create', data: ['outlet_id' => $this->indoor->outlet_id, 'name' => 'Garden', 'sort' => 4, 'is_active' => true])
        ->assertHasNoFormErrors();

    $t2 = DiningTable::query()->where('code', 'T2')->sole();
    Livewire::test(ManageDiningTables::class)
        ->assertCanSeeTableRecords(DiningTable::query()->orderBy('sort')->limit(10)->get())
        ->callAction('create', data: tableData())
        ->assertHasNoFormErrors()
        ->callAction(TestAction::make('edit')->table($t2), data: ['seats' => 5, 'shape' => 'long'])
        ->assertHasNoFormErrors();

    expect(FloorSection::query()->where('name', 'Garden')->exists())->toBeTrue()
        ->and(DiningTable::query()->where('code', 'T9')->exists())->toBeTrue()
        ->and($t2->fresh()->only(['seats', 'shape']))->toBe(['seats' => 5, 'shape' => TableShape::Long]);
});

it('lets a manager but not a cashier manage tables', function (): void {
    signInAs('manager');
    $this->get('/admin/dining-tables')->assertOk();
    $this->get('/admin/floor-sections')->assertOk();

    signInAs('cashier');
    $this->get('/admin/dining-tables')->assertForbidden();
});
