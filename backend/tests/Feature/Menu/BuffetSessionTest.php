<?php

use App\Core\Enums\CatalogKind;
use App\Core\Models\CatalogVersion;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use App\Modules\Menu\Actions\SaveBuffetSession;
use App\Modules\Menu\Enums\GuestKind;
use App\Modules\Menu\Filament\Resources\BuffetSessions\Pages\ManageBuffetSessions;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use Database\Seeders\BuffetSessionSeeder;
use Database\Seeders\CoreSeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, BuffetSessionSeeder::class]);
    $this->terminal = Terminal::query()->where('code', 'POS-01')->sole();
    $this->outlet = $this->terminal->outlet_id;
    $this->cover = fn (string $code): string => MenuItem::query()->where('code', $code)->value('id');

    // Breakfast's own cover dishes: 801 to 804 belong to the seeded Lunch and Dinner.
    foreach (['805' => ['801', 'Breakfast buffet, adult'], '806' => ['802', 'Breakfast buffet, child']] as $code => [$from, $name]) {
        $item = MenuItem::query()->where('code', $from)->sole()->replicate()->fill(['code' => $code, 'name' => $name]);
        $item->save();
        MenuItemOutlet::query()->create(['menu_item_id' => $item->id, 'outlet_id' => $this->outlet]);
    }
});

/** @return array<string, mixed> */
function sessionData(array $overrides = []): array
{
    return [
        'outlet_id' => test()->outlet,
        'name' => 'Breakfast',
        'starts_at' => '07:00',
        'ends_at' => '10:30',
        'sort' => 0,
        'is_active' => true,
        'adult_item_id' => (test()->cover)('805'),
        'child_item_id' => (test()->cover)('806'),
        ...$overrides,
    ];
}

describe('seeded sessions', function (): void {
    it('seeds the prototype\'s Lunch and Dinner on their cover dishes, once', function (): void {
        $this->seed(BuffetSessionSeeder::class);

        $sessions = BuffetSession::query()->with('rates.menuItem')->orderBy('sort')->get();
        expect($sessions->map(fn (BuffetSession $s): string => $s->name.' '.$s->hours().' '.$s->rates->sortBy(fn ($r) => $r->guest_kind->value)->pluck('menuItem.code')->implode('/'))->all())
            ->toBe(['Lunch 12:00 to 15:30 801/802', 'Dinner 19:00 to 22:30 803/804']);
    });
});

describe('menu API', function (): void {
    beforeEach(fn () => Sanctum::actingAs($this->terminal));

    it('gives the terminal the outlet\'s active sessions in order, with their cover dishes', function (): void {
        BuffetSession::query()->where('name', 'Lunch')->update(['sort' => 5]);

        expect($this->getJson('api/menu')->assertOk()->json('data.buffet_sessions'))->toBe([
            ['id' => BuffetSession::query()->where('name', 'Dinner')->value('id'), 'name' => 'Dinner', 'starts_at' => '19:00', 'ends_at' => '22:30', 'adult_item_id' => ($this->cover)('803'), 'child_item_id' => ($this->cover)('804')],
            ['id' => BuffetSession::query()->where('name', 'Lunch')->value('id'), 'name' => 'Lunch', 'starts_at' => '12:00', 'ends_at' => '15:30', 'adult_item_id' => ($this->cover)('801'), 'child_item_id' => ($this->cover)('802')],
        ]);
    });

    it('leaves out a switched-off session, another outlet\'s, and one whose cover this outlet doesn\'t sell', function (): void {
        BuffetSession::query()->where('name', 'Lunch')->update(['is_active' => false]);
        BuffetSession::query()->create(['outlet_id' => Outlet::factory()->create()->id, 'name' => 'Brunch', 'starts_at' => '09:00', 'ends_at' => '11:00']);
        $this->getJson('api/menu')->assertJsonPath('data.buffet_sessions.0.name', 'Dinner')->assertJsonCount(1, 'data.buffet_sessions');

        MenuItemOutlet::query()->where('menu_item_id', ($this->cover)('804'))->delete();
        $this->getJson('api/menu')->assertJsonCount(0, 'data.buffet_sessions');
    });
});

describe('saving a session', function (): void {
    beforeEach(fn () => $this->admin = signInAs('admin'));

    it('adds a session with its covers, logs it and tells the terminals', function (): void {
        $version = CatalogVersion::query()->where('outlet_id', $this->outlet)->where('kind', CatalogKind::Menu)->value('version');

        $session = app(SaveBuffetSession::class)->handle(null, sessionData(), $this->admin);

        expect($session->hours())->toBe('07:00 to 10:30')
            ->and($session->rates->pluck('menu_item_id', 'guest_kind.value')->all())->toBe(['adult' => ($this->cover)('805'), 'child' => ($this->cover)('806')])
            ->and(CatalogVersion::query()->where('outlet_id', $this->outlet)->where('kind', CatalogKind::Menu)->value('version'))->toBe($version + 1)
            ->and(Activity::query()->where('log_name', 'menu')->latest('id')->first()->description)->toBe('Buffet session Breakfast added');
    });

    it('swaps a cover dish without adding a second rate', function (): void {
        $lunch = BuffetSession::query()->where('name', 'Lunch')->sole();

        app(SaveBuffetSession::class)->handle($lunch, sessionData(['name' => 'Lunch', 'starts_at' => '12:00', 'ends_at' => '15:30', 'adult_item_id' => ($this->cover)('805'), 'child_item_id' => ($this->cover)('802')]), $this->admin);

        expect($lunch->rates()->count())->toBe(2)
            ->and($lunch->fresh()->coverItemId(GuestKind::Adult))->toBe(($this->cover)('805'))
            ->and(Activity::query()->where('log_name', 'menu')->latest('id')->first()->properties['covers'])->toBe(['adult' => '805']);
    });

    it('refuses bad hours', function (array $hours, string $field, string $message): void {
        expect(fn () => app(SaveBuffetSession::class)->handle(null, sessionData($hours), $this->admin))
            ->toThrow(ValidationException::class, $message);
    })->with([
        'not a time' => [['starts_at' => '7am'], 'starts_at', 'Enter a time as hours and minutes, e.g. 12:00.'],
        'ends first' => [['starts_at' => '10:00', 'ends_at' => '09:00'], 'ends_at', 'The session must end after it starts.'],
        'overlaps lunch' => [['starts_at' => '15:00', 'ends_at' => '16:00'], 'starts_at', 'These hours overlap Lunch (12:00 to 15:30).'],
    ]);

    it('lets a switched-off session keep overlapping hours', function (): void {
        $session = app(SaveBuffetSession::class)->handle(null, sessionData(['starts_at' => '15:00', 'ends_at' => '16:00', 'is_active' => false]), $this->admin);

        expect($session->exists)->toBeTrue();
    });

    it('takes only a buffet cover dish sold at the outlet', function (string $code): void {
        if ($code === '803') {
            MenuItemOutlet::query()->where('menu_item_id', ($this->cover)('803'))->delete();
        }

        expect(fn () => app(SaveBuffetSession::class)->handle(null, sessionData(['adult_item_id' => ($this->cover)($code)]), $this->admin))
            ->toThrow(ValidationException::class, 'Pick a buffet cover dish sold at this outlet.');
    })->with(['an ordinary dish' => '101', 'not sold here' => '803']);

    it('needs two different cover dishes, not used by another active session', function (): void {
        expect(fn () => app(SaveBuffetSession::class)->handle(null, sessionData(['child_item_id' => ($this->cover)('805')]), $this->admin))
            ->toThrow(ValidationException::class, 'Pick a different dish for children.');

        $breakfast = app(SaveBuffetSession::class)->handle(null, sessionData(), $this->admin);
        expect($breakfast->exists)->toBeTrue();

        expect(fn () => app(SaveBuffetSession::class)->handle(null, sessionData(['name' => 'Brunch', 'starts_at' => '10:30', 'ends_at' => '11:30', 'adult_item_id' => ($this->cover)('802')]), $this->admin))
            ->toThrow(ValidationException::class, '802 Lunch buffet, child is already a cover of Lunch.');

        expect(fn () => app(SaveBuffetSession::class)->handle(null, sessionData(['name' => 'Brunch', 'starts_at' => '10:30', 'ends_at' => '11:30']), $this->admin))
            ->toThrow(ValidationException::class, '805 Breakfast buffet, adult is already a cover of Breakfast.');
    });

});

describe('admin screen', function (): void {
    it('adds and edits a session from Admin → Menu → Buffet sessions', function (): void {
        signInAs('admin');
        $lunch = BuffetSession::query()->where('name', 'Lunch')->sole();

        Livewire::test(ManageBuffetSessions::class)
            ->assertCanSeeTableRecords(BuffetSession::all())
            ->callAction('create', data: sessionData())
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make('edit')->table($lunch), data: ['ends_at' => '16:00'])
            ->assertHasNoFormErrors();

        expect(BuffetSession::query()->where('name', 'Breakfast')->exists())->toBeTrue()
            ->and($lunch->fresh()->ends_at)->toBe('16:00:00');
    });

    it('shows the Action\'s message under the field', function (): void {
        signInAs('admin');

        Livewire::test(ManageBuffetSessions::class)
            ->callAction('create', data: sessionData(['starts_at' => '15:00', 'ends_at' => '16:00']))
            ->assertNotified('These hours overlap Lunch (12:00 to 15:30).')
            ->assertActionMounted('create');
    });

    it('lets a manager but not a cashier manage buffet sessions', function (): void {
        signInAs('manager');
        $this->get('/admin/buffet-sessions')->assertOk();

        signInAs('cashier');
        $this->get('/admin/buffet-sessions')->assertForbidden();
    });
});
