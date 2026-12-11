<?php

namespace App\Modules\Menu\Filament\Resources\Dishes;

use App\Core\Enums\OrderType;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Modules\Inventory\Filament\TrackStockSection;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\CreateDish;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\DishForm;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\EditDish;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\ListDishes;
use App\Modules\Menu\Filament\Resources\OptionGroups\OptionGroupResource;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\ModifierGroup;
use App\Modules\Menu\Models\Station;
use App\Modules\Menu\Models\TaxRate;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Dishes, drinks and bought-in items, with their code (spec §2.3), options (§2.5), where they
 * are sold and made, their place in Popular (§2.1) and prices per order type. Saved together
 * by SaveMenuItem.
 */
class DishResource extends Resource
{
    protected static ?string $model = MenuItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Menu';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'dish';

    protected static ?string $navigationLabel = 'Dishes';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;

        return $schema
            ->components([
                Section::make()
                    ->columns(6)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('code')
                            ->hintIcon($info, 'The 3-digit code cashiers key with 123, e.g. 101. It starts with the category\'s digit.')
                            ->required()
                            ->regex('/^\d{3}$/')
                            ->validationMessages(['regex' => 'The code has 3 digits, e.g. 101.'])
                            ->maxLength(3),
                        TextInput::make('name')
                            ->hintIcon($info, 'As the POS tile and the bill show it.')
                            ->required()
                            ->maxLength(120)
                            ->columnSpan(3),
                        TextInput::make('ticket_name')
                            ->label('Name on tickets')
                            ->hintIcon($info, 'A shorter name for kitchen and bar tickets. Empty: the name.')
                            ->maxLength(60)
                            ->columnSpan(2),
                        Select::make('menu_category_id')
                            ->label('Category')
                            ->relationship('category', 'name', fn (Builder $query): Builder => $query->where('is_active', true)->orderBy('sort'))
                            ->required()
                            ->columnSpan(2),
                        Select::make('kind')
                            ->options(MenuItemKind::class)
                            ->default(MenuItemKind::Dish)
                            ->hintIcon($info, 'Bought-in items are sold as they are: bottled water, a milk packet.')
                            ->required()
                            ->live()
                            ->columnSpan(2),
                        Select::make('tax_rate_id')
                            ->label('Tax rate')
                            ->hintIcon($info, 'The tax added to this dish. New dishes get the default tax rate.')
                            ->options(fn (): array => TaxRate::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->default(fn (): ?string => TaxRate::query()->where('is_default', true)->value('id'))
                            ->required()
                            ->columnSpan(2),
                        TextInput::make('base_price')
                            ->label('Price')
                            ->prefix(fn (): string => SaveThroughAction::currency())
                            ->required()
                            ->regex('/^\d{1,10}(\.\d{1,2})?$/')
                            ->validationMessages(['regex' => 'Enter the price, e.g. 1650.'])
                            ->columnSpan(1),
                        TextInput::make('cost_price')
                            ->label('Cost')
                            ->prefix(fn (): string => SaveThroughAction::currency())
                            ->hintIcon($info, 'Optional, for profit reports until Inventory is on.')
                            ->regex('/^\d{1,10}(\.\d{1,2})?$/')
                            ->validationMessages(['regex' => 'Enter the cost, e.g. 600, or leave it empty.'])
                            ->columnSpan(1),
                        TextInput::make('barcode')
                            ->hintIcon($info, 'Optional. Scanning it adds the item like a tile tap.')
                            ->regex('/^\d{8,14}$/')
                            ->validationMessages(['regex' => 'A barcode has 8 to 14 digits.'])
                            ->maxLength(14)
                            ->columnSpan(2),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->inline(false),
                        Select::make('modifier_group_ids')
                            ->label('Add-ons & choices')
                            ->multiple()
                            ->options(fn (): array => self::optionGroupOptions())
                            ->hintIcon($info, 'Extras and choices the waiter is asked for, such as spice level or extra cheese, in the order the POS shows them.')
                            ->columnSpanFull(),
                    ]),
                // Inventory (F14): Track stock for bought-in items, only while the module is on.
                ...(Modules::enabled('Inventory') ? [TrackStockSection::make()] : []),
                Section::make('Outlets')
                    ->description('Where it is sold, the kitchen or bar that makes it (its ticket goes there), and its place in Popular.')
                    ->icon(Heroicon::OutlinedBuildingStorefront)
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('outlets')
                            ->hiddenLabel()
                            ->default(fn (): array => DishForm::outletRows(null))
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->table([
                                TableColumn::make('Outlet')->alignment(Alignment::Start),
                                TableColumn::make('Sold here')->alignment(Alignment::Center)->width('8rem'),
                                TableColumn::make('Made at')->width('14rem'),
                                TableColumn::make('Place in Popular')->width('10rem'),
                            ])
                            ->schema([
                                Hidden::make('outlet_id'),
                                Text::make(fn (Get $get): string => (string) $get('outlet_name'))->weight(FontWeight::Medium),
                                Toggle::make('sold')->hiddenLabel(),
                                Select::make('station_id')
                                    ->hiddenLabel()
                                    ->placeholder('No ticket')
                                    ->options(fn (Get $get): array => Station::query()->where('outlet_id', $get('outlet_id'))->where('is_active', true)->orderBy('sort')->pluck('name', 'id')->all()),
                                TextInput::make('popular_sort')
                                    ->hiddenLabel()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(99)
                                    ->placeholder('Not in Popular'),
                            ]),
                    ]),
                Section::make('Prices per order type')
                    ->description('Optional. A price here replaces the price above for that outlet or order type.')
                    ->icon(Heroicon::OutlinedCurrencyDollar)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        Repeater::make('prices')
                            ->hiddenLabel()
                            ->addActionLabel('Add a price')
                            ->defaultItems(0)
                            ->table([
                                TableColumn::make('Outlet'),
                                TableColumn::make('Order type'),
                                TableColumn::make('Price')->width('12rem'),
                            ])
                            ->schema([
                                Select::make('outlet_id')
                                    ->hiddenLabel()
                                    ->placeholder('Every outlet')
                                    // A price for a switched-off outlet stays on the form, so Save keeps it.
                                    ->options(fn (Get $get): array => Outlet::query()->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($get('outlet_id')))->orderBy('name')->pluck('name', 'id')->all()),
                                Select::make('order_type')
                                    ->hiddenLabel()
                                    ->placeholder('Every order type')
                                    ->options(OrderType::class),
                                TextInput::make('price')
                                    ->hiddenLabel()
                                    ->prefix(fn (): string => SaveThroughAction::currency())
                                    ->required()
                                    ->regex('/^\d{1,10}(\.\d{1,2})?$/')
                                    ->validationMessages(['regex' => 'Enter the price, e.g. 1650.']),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['category', 'outlets.station'])->withCount('modifierGroups'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->sortable(),
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (MenuItem $record): string => $record->category->name ?? '')
                    ->sortable(),
                TextColumn::make('kind')
                    ->badge()
                    ->icon(fn (MenuItemKind $state): Heroicon => match ($state) {
                        MenuItemKind::Dish => Heroicon::OutlinedFire,
                        MenuItemKind::Drink => Heroicon::OutlinedBeaker,
                        MenuItemKind::Retail => Heroicon::OutlinedShoppingBag,
                        MenuItemKind::BuffetCover => Heroicon::OutlinedUserGroup,
                        MenuItemKind::Other => Heroicon::OutlinedTag,
                    })
                    ->color(fn (MenuItemKind $state): string => match ($state) {
                        MenuItemKind::Dish => 'warning',
                        MenuItemKind::Drink => 'info',
                        MenuItemKind::Retail => 'primary',
                        MenuItemKind::BuffetCover => 'success',
                        MenuItemKind::Other => 'gray',
                    }),
                TextColumn::make('base_price')
                    ->label('Price')
                    ->numeric(2)
                    ->prefix(fn (): string => SaveThroughAction::currency().' ')
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('made_at')
                    ->label('Made at')
                    ->state(fn (MenuItem $record): string => $record->outlets->map(fn ($link): string => $link->station->name ?? 'No ticket')->unique()->implode(', ') ?: 'Not sold')
                    ->color('gray'),
                TextColumn::make('modifier_groups_count')
                    ->label('Add-ons & choices')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'primary' : 'gray'),
                TextColumn::make('barcode')
                    ->fontFamily('mono')
                    ->copyable()
                    ->placeholder('–'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('menu_category_id')->label('Category')->relationship('category', 'name'),
                SelectFilter::make('kind')->options(MenuItemKind::class),
                SelectFilter::make('outlet')
                    ->label('Outlet')
                    ->options(fn (): array => Outlet::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('outlets', fn (Builder $q): Builder => $q->where('outlet_id', $data['value']))
                        : $query),
                SelectFilter::make('station')
                    ->label('Made at')
                    ->options(fn (): array => Station::query()->with('outlet')->get()->mapWithKeys(fn (Station $s): array => [$s->getKey() => $s->name.' ('.($s->outlet->name ?? '').')'])->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('outlets', fn (Builder $q): Builder => $q->where('station_id', $data['value']))
                        : $query),
                TernaryFilter::make('options')
                    ->label('Add-ons & choices')
                    ->trueLabel('Has options')
                    ->falseLabel('No options')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->has('modifierGroups'),
                        false: fn (Builder $query): Builder => $query->doesntHave('modifierGroups'),
                    ),
                TernaryFilter::make('barcode')
                    ->label('Barcode')
                    ->nullable()
                    ->trueLabel('Has a barcode')
                    ->falseLabel('No barcode'),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    /** @return array<string, string> "Protein (Chicken, Egg −150, …)", so two groups with one name can be told apart */
    public static function optionGroupOptions(): array
    {
        return ModifierGroup::query()->where('is_active', true)->with(['modifiers' => fn ($q) => $q->where('is_active', true)])->orderBy('name')->get()
            ->mapWithKeys(fn (ModifierGroup $g): array => [
                $g->getKey() => $g->name.' ('.$g->modifiers->map(fn (Modifier $m): string => OptionGroupResource::optionLabel($m))->implode(', ').')',
            ])->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDishes::route('/'),
            'create' => CreateDish::route('/create'),
            'edit' => EditDish::route('/{record}/edit'),
        ];
    }
}
