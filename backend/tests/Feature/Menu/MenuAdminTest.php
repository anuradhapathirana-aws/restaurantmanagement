<?php

use App\Core\Catalog\CatalogVersions;
use App\Core\Enums\CatalogKind;
use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Modules\Menu\Actions\SaveMenuCategory;
use App\Modules\Menu\Actions\SaveMenuItem;
use App\Modules\Menu\Actions\SaveModifierGroup;
use App\Modules\Menu\Actions\SaveTaxRate;
use App\Modules\Menu\Events\MenuChanged;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\CreateDish;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\EditDish;
use App\Modules\Menu\Filament\Resources\OptionGroups\Pages\ManageOptionGroups;
use App\Modules\Menu\Models\MenuCategory;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\Station;
use App\Modules\Menu\Models\TaxRate;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->admin = signInAs('admin');
    $this->outlet = Outlet::factory()->create(['name' => 'Main restaurant']);
    $this->vat = TaxRate::query()->create(['name' => 'VAT 18%', 'rate' => '18.00', 'is_default' => true]);
    $this->category = MenuCategory::query()->create(['name' => 'Sri Lankan', 'code_digit' => '1', 'colour_light' => '#BF5F1A', 'colour_dark' => '#E58C4C']);
    $this->kitchen = Station::query()->create(['outlet_id' => $this->outlet->id, 'code' => 'kitchen', 'name' => 'Kitchen', 'ticket_prefix' => 'KOT', 'ticket_title' => 'KITCHEN ORDER TICKET']);
});

/** @return array<string, mixed> */
function dishData(array $overrides = []): array
{
    return [
        'menu_category_id' => test()->category->id,
        'code' => '101',
        'name' => 'Chicken Kottu',
        'kind' => 'dish',
        'base_price' => '1650',
        'tax_rate_id' => test()->vat->id,
        'outlets' => [['outlet_id' => test()->outlet->id, 'sold' => true, 'station_id' => test()->kitchen->id, 'popular_sort' => 1]],
        ...$overrides,
    ];
}

it('refuses a tax rate that is not a number or has more than 2 decimals', function (string $rate): void {
    expect(fn () => app(SaveTaxRate::class)->handle(null, ['name' => 'Odd', 'rate' => $rate], $this->admin))
        ->toThrow(ValidationException::class, 'Enter a rate from 0 to 100.');
})->with(['abc', '18.125']);

describe('dishes', function (): void {
    it('saves a dish with its outlet, station, Popular place and options, and tells the terminals', function (): void {
        Event::fake([MenuChanged::class]);
        $spice = app(SaveModifierGroup::class)->handle(null, ['name' => 'Spice level', 'selection' => 'single', 'modifiers' => [['name' => 'Mild', 'price_delta' => '0'], ['name' => 'Hot', 'price_delta' => '0']]], $this->admin);
        $before = app(CatalogVersions::class)->version($this->outlet->id, CatalogKind::Menu);

        $item = app(SaveMenuItem::class)->handle(null, dishData(['modifier_group_ids' => [$spice->id]]), $this->admin);

        $link = $item->outlets()->sole();
        expect($item->base_price)->toBe('1650.00')
            ->and($link->station_id)->toBe($this->kitchen->id)
            ->and($link->popular_sort)->toBe(1)
            ->and($item->modifierGroups->modelKeys())->toBe([$spice->id])
            ->and(app(CatalogVersions::class)->version($this->outlet->id, CatalogKind::Menu))->toBe($before + 1);
        Event::assertDispatched(MenuChanged::class, fn (MenuChanged $e): bool => $e->outletId === $this->outlet->id);
    });

    it('refuses a bad, taken or wrong-category code, and a taken barcode', function (array $data, string $message): void {
        app(SaveMenuItem::class)->handle(null, dishData(['barcode' => '4792024000105']), $this->admin);

        expect(fn () => app(SaveMenuItem::class)->handle(null, dishData($data), $this->admin))
            ->toThrow(ValidationException::class, $message);
    })->with([
        'two digits' => [['code' => '11'], 'The code has 3 digits, e.g. 101.'],
        'taken' => [['code' => '101'], '101 is already Chicken Kottu.'],
        'wrong category' => [['code' => '201'], 'Dishes in this category have codes 1xx.'],
        'taken barcode' => [['code' => '102', 'barcode' => '4792024000105'], 'That barcode is already on 101 Chicken Kottu.'],
        'short barcode' => [['code' => '102', 'barcode' => '12345'], 'A barcode has 8 to 14 digits.'],
        'negative price' => [['code' => '102', 'base_price' => '-5'], 'Enter the price.'],
    ]);

    it('allows any code in a category with no code digit', function (): void {
        $other = MenuCategory::query()->create(['name' => 'Specials', 'colour_light' => '#000000', 'colour_dark' => '#FFFFFF']);

        expect(app(SaveMenuItem::class)->handle(null, dishData(['menu_category_id' => $other->id, 'code' => '905']), $this->admin)->code)->toBe('905');
    });

    it('keeps the link to a switched-off outlet that is not on the form', function (): void {
        $pool = Outlet::factory()->create(['name' => 'Pool bar']);
        $item = app(SaveMenuItem::class)->handle(null, dishData(['outlets' => [
            ['outlet_id' => $this->outlet->id, 'sold' => true],
            ['outlet_id' => $pool->id, 'sold' => true, 'popular_sort' => 3],
        ], 'prices' => [['outlet_id' => $pool->id, 'order_type' => null, 'price' => '1800']]]), $this->admin);
        $pool->update(['is_active' => false]);

        app(SaveMenuItem::class)->handle($item, dishData(['name' => 'Chicken Kottu (large)', 'outlets' => [['outlet_id' => $this->outlet->id, 'sold' => true]], 'prices' => [['outlet_id' => $pool->id, 'order_type' => null, 'price' => '1800']]]), $this->admin);

        expect($item->outlets()->where('outlet_id', $pool->id)->value('popular_sort'))->toBe(3)
            ->and($item->prices()->where('outlet_id', $pool->id)->value('price'))->toBe('1800.00');

        app(SaveMenuItem::class)->handle($item, dishData(['outlets' => [['outlet_id' => $this->outlet->id, 'sold' => false]]]), $this->admin);
        expect($item->outlets()->where('outlet_id', $this->outlet->id)->exists())->toBeFalse()
            ->and($item->outlets()->where('outlet_id', $pool->id)->exists())->toBeTrue();
    });

    it('takes only active option groups', function (): void {
        $off = app(SaveModifierGroup::class)->handle(null, ['name' => 'Old sauces', 'selection' => 'single', 'is_active' => false, 'modifiers' => [['name' => 'Mint', 'price_delta' => '0']]], $this->admin);

        expect(fn () => app(SaveMenuItem::class)->handle(null, dishData(['modifier_group_ids' => [$off->id]]), $this->admin))
            ->toThrow(ValidationException::class, 'Choose active option groups.')
            ->and(fn () => app(SaveMenuItem::class)->handle(null, dishData(['modifier_group_ids' => ['01JXXXXXXXXXXXXXXXXXXXXXXX']]), $this->admin))
            ->toThrow(ValidationException::class, 'Choose active option groups.');
    });

    it('takes only a station of the same outlet', function (): void {
        $elsewhere = Station::query()->create(['outlet_id' => Outlet::factory()->create()->id, 'code' => 'bar', 'name' => 'Bar', 'ticket_prefix' => 'BOT', 'ticket_title' => 'BAR']);

        expect(fn () => app(SaveMenuItem::class)->handle(null, dishData(['outlets' => [['outlet_id' => $this->outlet->id, 'station_id' => $elsewhere->id]]]), $this->admin))
            ->toThrow(ValidationException::class, 'Choose a station of this outlet.');
    });

    it('logs every price change with the old and the new price', function (): void {
        $item = app(SaveMenuItem::class)->handle(null, dishData(), $this->admin);

        app(SaveMenuItem::class)->handle($item, dishData([
            'base_price' => '1750',
            'prices' => [['outlet_id' => null, 'order_type' => OrderType::Delivery->value, 'price' => '1900']],
        ]), $this->admin);

        $log = Activity::query()->where('log_name', 'menu')->where('event', 'updated')->latest('id')->first();
        expect($log->properties['price_changes'])->toEqual([
            ['price' => 'Base price', 'old' => '1650.00', 'new' => '1750.00'],
            ['price' => '*|delivery', 'old' => null, 'new' => '1900.00'],
        ]);
    });

    it('stops selling at an outlet that is switched off for the dish', function (): void {
        $item = app(SaveMenuItem::class)->handle(null, dishData(), $this->admin);

        app(SaveMenuItem::class)->handle($item, dishData(['outlets' => [['outlet_id' => $this->outlet->id, 'sold' => false]]]), $this->admin);

        expect($item->outlets()->count())->toBe(0);
    });

    it('adds a dish from Admin → Menu → Dishes, with a row per outlet', function (): void {
        $page = Livewire::test(CreateDish::class);
        expect(collect($page->get('data.outlets'))->pluck('outlet_name')->all())->toBe(['Main restaurant']);
        $page
            ->fillForm([
                'code' => '101',
                'name' => 'Chicken Kottu',
                'menu_category_id' => $this->category->id,
                'kind' => 'dish',
                'tax_rate_id' => $this->vat->id,
                'base_price' => '1650',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        expect(MenuItem::query()->where('code', '101')->sole()->outlets()->sole()->outlet_id)->toBe($this->outlet->id);
    });

    it('shows the Action\'s message under the field on the dish page', function (): void {
        $item = app(SaveMenuItem::class)->handle(null, dishData(), $this->admin);
        app(SaveMenuItem::class)->handle(null, dishData(['code' => '102', 'name' => 'Hoppers']), $this->admin);

        Livewire::test(EditDish::class, ['record' => $item->getKey()])
            ->fillForm(['code' => '102'])
            ->call('save')
            ->assertHasFormErrors(['code' => '102 is already Hoppers.']);
    });
});

describe('option groups', function (): void {
    it('switches off an option taken out of the list and logs a price change', function (): void {
        $group = app(SaveModifierGroup::class)->handle(null, ['name' => 'Protein', 'selection' => 'single', 'modifiers' => [
            ['name' => 'Chicken', 'price_delta' => '0'], ['name' => 'Egg', 'price_delta' => '-150'],
        ]], $this->admin);
        $chicken = $group->modifiers()->where('name', 'Chicken')->sole();

        Livewire::test(ManageOptionGroups::class)
            ->callAction(TestAction::make('edit')->table($group), data: ['modifiers' => [['id' => $chicken->id, 'name' => 'Chicken', 'price_delta' => '100', 'is_active' => true]]])
            ->assertHasNoFormErrors();

        expect(Modifier::query()->where('name', 'Egg')->sole()->is_active)->toBeFalse()
            ->and($chicken->fresh()->price_delta)->toBe('100.00')
            ->and(Activity::query()->where('log_name', 'menu')->latest('id')->first()->properties['price_changes'])
            ->toEqual([['option' => 'Chicken', 'old' => '0.00', 'new' => '100.00']]);
    });

    it('needs at least one option, and a choose-one group takes exactly one', function (): void {
        expect(fn () => app(SaveModifierGroup::class)->handle(null, ['name' => 'Empty', 'selection' => 'single', 'modifiers' => []], $this->admin))
            ->toThrow(ValidationException::class, 'Add at least one option.');

        $group = app(SaveModifierGroup::class)->handle(null, ['name' => 'Spice', 'selection' => 'single', 'max_select' => 5, 'modifiers' => [['name' => 'Hot', 'price_delta' => '0']]], $this->admin);
        expect([$group->min_select, $group->max_select])->toBe([1, 1]);
    });
});

describe('categories and tax rates', function (): void {
    it('refuses a code digit another active category uses', function (): void {
        expect(fn () => app(SaveMenuCategory::class)->handle(null, ['name' => 'Rice', 'code_digit' => '1', 'colour_light' => '#111111', 'colour_dark' => '#EEEEEE'], $this->admin))
            ->toThrow(ValidationException::class, 'Another category already uses 1xx codes.');
    });

    it('keeps one default tax rate', function (): void {
        $exempt = app(SaveTaxRate::class)->handle(null, ['name' => 'Exempt', 'rate' => '0', 'is_default' => true], $this->admin);

        expect($exempt->is_default)->toBeTrue()->and($this->vat->fresh()->is_default)->toBeFalse();
    });

    it('lets a manager but not a cashier manage the menu', function (): void {
        signInAs('manager');
        $this->get('/admin/dishes')->assertOk();

        signInAs('cashier');
        $this->get('/admin/dishes')->assertForbidden();
    });
});
