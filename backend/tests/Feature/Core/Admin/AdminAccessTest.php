<?php

use App\Core\Enums\SettingScope;
use App\Core\Filament\Resources\Outlets\Pages\ListOutlets;
use App\Core\Filament\Resources\Printers\Pages\ManagePrinters;
use App\Core\Filament\Resources\ScheduledChanges\Pages\ListScheduledChanges;
use App\Core\Filament\Resources\Terminals\Pages\ManageTerminals;
use App\Core\Settings\Actions\UpdateSetting;
use App\Modules\Auth\Filament\Resources\Staff\Pages\ManageStaff;
use App\Modules\Auth\Filament\Resources\Staff\StaffResource;
use App\Modules\Menu\Filament\Resources\Categories\Pages\ManageCategories;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\ListDishes;
use App\Modules\Menu\Filament\Resources\OptionGroups\Pages\ManageOptionGroups;
use App\Modules\Menu\Filament\Resources\TaxRates\Pages\ManageTaxRates;
use App\Providers\Filament\AdminPanelProvider;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Panel;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Livewire\Livewire;

/**
 * Who sees which admin screen (CLAUDE.md, Permissions): only admins and managers enter
 * /admin; managers get POS settings and Terminals, not the installation-wide screens.
 */
dataset('admin screens', [
    'POS settings' => ['/admin/pos-settings'],
    'Outlets' => ['/admin/outlets'],
    'Terminals' => ['/admin/terminals'],
    'Printers' => ['/admin/printers'],
    'Scheduled changes' => ['/admin/scheduled-changes'],
    'About this installation' => ['/admin/about'],
    'Dishes' => ['/admin/dishes'],
    'Add a dish' => ['/admin/dishes/create'],
    'Categories' => ['/admin/categories'],
    'Option groups' => ['/admin/option-groups'],
    'Tax rates' => ['/admin/tax-rates'],
]);

it('lets an admin open every core screen', function (string $url): void {
    signInAs('admin');

    $this->get($url)->assertOk();
})->with('admin screens');

it('keeps staff who are not admins or managers out of the admin panel', function (string $role): void {
    signInAs($role);

    $this->get('/admin/pos-settings')->assertForbidden();
})->with(['cashier', 'waiter', 'reception', 'kitchen', 'bar']);

it('gives a manager POS settings, Terminals, Staff, the menu and About only', function (): void {
    signInAs('manager');

    $this->get('/admin/pos-settings')->assertOk();
    $this->get('/admin/dishes')->assertOk();
    $this->get('/admin/option-groups')->assertOk();
    $this->get('/admin/tax-rates')->assertOk();
    $this->get('/admin/terminals')->assertOk();
    $this->get('/admin/staff')->assertOk();
    $this->get('/admin/about')->assertOk();
    $this->get('/admin/outlets')->assertForbidden();
    $this->get('/admin/printers')->assertForbidden();
    $this->get('/admin/scheduled-changes')->assertForbidden();
});

it('says on the About page that a development computer has no licence', function (): void {
    signInAs('admin');

    $this->get('/admin/about')
        ->assertOk()
        ->assertSee('Unlicensed')
        ->assertSee('There is no licence file. This is allowed on a development computer');
});

it('loads the admin stylesheet, with the logo and collapse button in the sidebar and no top bar', function (): void {
    signInAs('admin');

    $this->get('/admin/terminals')
        ->assertOk()
        ->assertSee('css/admin.css?v=', false)
        ->assertSee('fi-sidebar-close-collapse-sidebar-btn', false)
        ->assertDontSee('class="fi-topbar"', false)
        ->assertDontSee('fi-global-search', false);
    expect(public_path('css/admin.css'))->toBeFile();
});

it('shows lists without a search box, with filters closed until opened', function (string $page): void {
    signInAs('admin');

    $table = Livewire::test($page)->instance()->getTable();

    expect($table->isSearchable())->toBeFalse()
        ->and($table->getFiltersLayout())->toBe(FiltersLayout::AboveContentCollapsible);
})->with([
    ListOutlets::class,
    ManagePrinters::class,
    ManageTerminals::class,
    ListScheduledChanges::class,
    ManageStaff::class,
    ListDishes::class,
    ManageCategories::class,
    ManageOptionGroups::class,
    ManageTaxRates::class,
]);

it('shows the hotel emblem with the words Admin Portal as the admin logo', function (): void {
    signInAs('admin');
    app(UpdateSetting::class)->handle('business.logo_emblem', 'branding/logo-emblem.png', SettingScope::Global);

    $this->get('/admin/terminals')
        ->assertOk()
        ->assertSee('storage/branding/logo-emblem.png', false)
        ->assertSee('pos-brand-emblem', false)
        ->assertSee('<span class="pos-brand-name">Admin Portal</span>', false);

    app(UpdateSetting::class)->handle('business.logo_emblem', null, SettingScope::Global);

    $this->get('/admin/terminals')
        ->assertOk()
        ->assertDontSee('pos-brand-emblem', false)
        ->assertSee('<span class="pos-brand-name">Admin Portal</span>', false);
});

it('gives every admin button an icon by default, which a screen can still change', function (): void {
    expect(CreateAction::make()->getIcon())->toBe(Heroicon::OutlinedPlusCircle)
        ->and(EditAction::make()->getIcon())->toBe(Heroicon::OutlinedPencilSquare)
        ->and(Action::make('save')->getIcon())->toBe(Heroicon::OutlinedCheckCircle)
        ->and(Action::make('submit')->getIcon())->toBe(Heroicon::OutlinedCheckCircle)
        ->and(Action::make('cancel')->getIcon())->toBe(Heroicon::OutlinedXCircle)
        ->and(Action::make('cancel')->icon(Heroicon::OutlinedTrash)->getIcon())->toBe(Heroicon::OutlinedTrash)
        ->and(Action::make('something_else')->getIcon())->toBeNull();
});

it('puts a search box inside every dropdown, unless a screen turns it off', function () {
    expect(Select::make('kind')->isSearchable())->toBeTrue()
        ->and(Select::make('kind')->searchable(false)->isSearchable())->toBeFalse();
});

it('gives every pop-up a small header band with the button\'s own icon, laid out from the start', function () {
    $pair = Action::make('pair')->icon(Heroicon::OutlinedLink);

    expect(CreateAction::make()->getModalIcon())->toBe(Heroicon::OutlinedPlusCircle)
        ->and($pair->getModalIcon())->toBe(Heroicon::OutlinedLink)
        ->and($pair->getModalAlignment())->toBe(Alignment::Start)
        ->and(Action::make('pair')->modalIcon(Heroicon::OutlinedKey)->getModalIcon())->toBe(Heroicon::OutlinedKey);
});

it('builds the panel as a web request does, with module screens found after its id is set', function (): void {
    // Filament reads its component cache (which needs the panel id) only outside the console,
    // so pretend to be a web request; the Pest run itself is a console run.
    $isConsole = new ReflectionProperty(app(), 'isRunningInConsole');
    $before = $isConsole->getValue(app());
    $isConsole->setValue(app(), false);

    try {
        $panel = (new AdminPanelProvider(app()))->panel(Panel::make());
    } finally {
        $isConsole->setValue(app(), $before);
    }

    expect($panel->getId())->toBe('admin')
        ->and($panel->getResources())->toContain(StaffResource::class);
});
