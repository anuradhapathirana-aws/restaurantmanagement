<?php

namespace App\Providers\Filament;

use App\Core\Filament\LiveValidation;
use App\Core\Filament\Pages\Dashboard;
use App\Core\Filament\Widgets\InstallationOverview;
use App\Core\Filament\Widgets\RecentChanges;
use App\Core\Licensing\Modules;
use App\Core\Settings\SettingsRepository;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Enums\FiltersResetActionPosition;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The admin panel (/admin), for admins and managers only (User::canAccessPanel).
 * Core screens live in app/Core/Filament. A module's screens live in
 * app/Modules/<Name>/Filament and load only while the module is on.
 *
 * Layout rules for every admin screen are in CLAUDE.md ("Admin panel UI"): fit the
 * screen, filters above tables, short fields side by side, help in tooltips.
 */
class AdminPanelProvider extends PanelProvider
{
    /**
     * The hotel logo's copper (#D69C6C ≈ oklch(0.74 0.087 60), shade 400) as a full palette.
     * Color::hex() would double the chroma into a bright orange, so the shades are set by hand;
     * 600 (filled buttons, links) is dark enough for bold white text (about 5:1).
     */
    private const COPPER = [
        50 => 'oklch(0.975 0.010 60)',
        100 => 'oklch(0.945 0.022 60)',
        200 => 'oklch(0.895 0.042 60)',
        300 => 'oklch(0.83 0.066 60)',
        400 => 'oklch(0.74 0.087 60)',
        500 => 'oklch(0.655 0.095 60)',
        600 => 'oklch(0.52 0.09 60)',
        700 => 'oklch(0.45 0.08 60)',
        800 => 'oklch(0.40 0.068 60)',
        900 => 'oklch(0.36 0.056 60)',
        950 => 'oklch(0.26 0.04 60)',
    ];

    public function panel(Panel $panel): Panel
    {
        $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(fn (): string => (string) app(SettingsRepository::class)->for()->string('business.name'))
            // The hotel's emblem (business.logo_emblem) with "Admin Portal"; the business name stays the tab title.
            ->brandLogo(fn (): HtmlString => self::brandLogo())
            ->brandLogoHeight('2rem')
            // The hotel logo's copper (#D69C6C) leads, with warm greys. The status colours stay the POS
            // prototype's (prototype-spec §0.2), so green, amber and red mean the same in both.
            ->colors([
                'primary' => self::COPPER,
                'success' => Color::hex('#127A4B'),
                'warning' => Color::hex('#A65A08'),
                'danger' => Color::hex('#B3261C'),
                'info' => Color::hex('#5A3FB3'),
                'gray' => Color::Stone,
            ])
            ->maxContentWidth(Width::Full)
            // No full-width top bar: the sidebar runs full height with the logo and the collapse
            // button in its header, the user menu in its footer; each page's header is the bar.
            ->topbar(false)
            ->globalSearch(false)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('16rem')
            ->spa()
            // Compact spacing, the coloured sidebar and the filter card (plain CSS, no build step).
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): HtmlString => self::stylesheet())
            ->navigationGroups([
                NavigationGroup::make('Menu'),
                // Inventory module (F14); empty, and so hidden, while the module is off.
                NavigationGroup::make('Inventory'),
                NavigationGroup::make('Settings'),
                NavigationGroup::make('System'),
                // The user manual (resources/manual) sits last, for every panel user.
                NavigationGroup::make('Help'),
            ])
            ->discoverResources(in: app_path('Core/Filament/Resources'), for: 'App\Core\Filament\Resources')
            ->discoverPages(in: app_path('Core/Filament/Pages'), for: 'App\Core\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                InstallationOverview::class,
                RecentChanges::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);

        // After id(): discovery reads the panel's id for its component cache.
        $this->discoverModuleScreens($panel);

        return $panel;
    }

    public function boot(): void
    {
        // Every table: compact, striped, a screen's worth of rows, filters shown above it.
        Table::configureUsing(fn (Table $table): Table => $table
            ->striped()
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersTriggerAction(fn (Action $action): Action => $action->link()->color('gray')->label('Filters')->icon(Heroicon::OutlinedFunnel)->size('sm'))
            ->filtersResetActionPosition(FiltersResetActionPosition::Footer)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 4, 'xl' => 6])
            ->deferFilters(false)
            ->persistFiltersInSession());

        // Sections take less height.
        Section::configureUsing(fn (Section $section): Section => $section->compact());

        // Every button has an icon (CLAUDE.md, "Admin panel UI"). Form and modal buttons by name;
        // a screen's own ->icon() still wins, because it runs after these defaults.
        Action::configureUsing(function (Action $action): void {
            $icon = match ($action->getName()) {
                'create', 'save', 'submit' => Heroicon::OutlinedCheckCircle,
                'createAnother' => Heroicon::OutlinedPlusCircle,
                'cancel' => Heroicon::OutlinedXCircle,
                default => null,
            };

            if ($icon !== null) {
                $action->icon($icon);
            }

            // Pop-ups: the button's own icon in the small header band, all laid out the same way
            // (confirmations too). A screen's ->modalIcon() / ->modalAlignment() still wins.
            $action
                ->modalIcon(fn (Action $action): string|BackedEnum|Htmlable|null => $action->getIcon())
                ->modalAlignment(Alignment::Start)
                ->extraModalWindowAttributes(LiveValidation::NO_BROWSER_CHECKS, merge: true);
        });
        CreateAction::configureUsing(fn (CreateAction $action): CreateAction => $action->icon(Heroicon::OutlinedPlusCircle));
        EditAction::configureUsing(fn (EditAction $action): EditAction => $action->icon(Heroicon::OutlinedPencilSquare));

        // Every form checks a field as soon as the user leaves it, and on Save shows the same
        // messages under the fields (the browser's own pop-up checks are switched off; the pop-up
        // window is itself the <form>, so actions get it above).
        foreach (LiveValidation::FIELDS as $field) {
            $field::configureUsing(fn (Field $component) => LiveValidation::apply($component));
        }
        Form::configureUsing(fn (Form $form): Form => $form->extraAttributes(LiveValidation::NO_BROWSER_CHECKS, merge: true));

        // Every dropdown has a search box inside it. A screen's ->searchable(false) still wins.
        Select::configureUsing(fn (Select $select): Select => $select->searchable());
    }

    /**
     * The emblem (an upload on the public disk, POS settings → Business), if one is set,
     * and the words "Admin Portal".
     */
    private static function brandLogo(): HtmlString
    {
        $emblem = app(SettingsRepository::class)->for()->string('business.logo_emblem');

        return new HtmlString(
            (blank($emblem) ? '' : '<img src="'.e(Storage::disk('public')->url($emblem)).'" alt="" class="pos-brand-emblem">')
            .'<span class="pos-brand-name">Admin Portal</span>'
        );
    }

    /**
     * public/css/admin.css, versioned by its modification time so a release reloads it.
     */
    private static function stylesheet(): HtmlString
    {
        $path = public_path('css/admin.css');

        return new HtmlString('<link rel="stylesheet" href="'.e(asset('css/admin.css')).'?v='.(is_file($path) ? filemtime($path) : 0).'">');
    }

    /**
     * Screens in app/Modules/<Name>/Filament/{Resources,Pages,Clusters}, for enabled modules only
     * (Modules: .env flag AND licence). The panel is built after every provider has
     * registered, so the module gate is ready here.
     */
    private function discoverModuleScreens(Panel $panel): void
    {
        $modules = app(Modules::class);

        foreach (glob(app_path('Modules/*/Filament'), GLOB_ONLYDIR) ?: [] as $path) {
            $module = basename(dirname($path));
            if (! $modules->isEnabled($module)) {
                continue;
            }

            if (is_dir("{$path}/Resources")) {
                $panel->discoverResources(in: "{$path}/Resources", for: "App\\Modules\\{$module}\\Filament\\Resources");
            }
            if (is_dir("{$path}/Pages")) {
                $panel->discoverPages(in: "{$path}/Pages", for: "App\\Modules\\{$module}\\Filament\\Pages");
            }
            // A cluster groups a module's pages under one sidebar entry (e.g. Inventory → Reports).
            if (is_dir("{$path}/Clusters")) {
                $panel->discoverClusters(in: "{$path}/Clusters", for: "App\\Modules\\{$module}\\Filament\\Clusters");
            }
        }
    }
}
