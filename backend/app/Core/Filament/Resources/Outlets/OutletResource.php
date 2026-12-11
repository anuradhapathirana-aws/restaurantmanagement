<?php

namespace App\Core\Filament\Resources\Outlets;

use App\Core\Enums\OutletKind;
use App\Core\Filament\Resources\Outlets\Pages\CreateOutlet;
use App\Core\Filament\Resources\Outlets\Pages\EditOutlet;
use App\Core\Filament\Resources\Outlets\Pages\ListOutlets;
use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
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
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Selling points inside the hotel (main restaurant, pool bar). Each outlet chooses its
 * order-type tabs and their service charge. Its address, phone and receipt footer are
 * outlet-level POS settings.
 */
class OutletResource extends Resource
{
    protected static ?string $model = Outlet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(6)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(100)
                            ->columnSpan(2),
                        TextInput::make('code')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'Short and unique, e.g. MAIN or POOL.')
                            ->required()
                            ->maxLength(20)
                            ->regex('/^[A-Za-z0-9_-]+$/')
                            ->validationMessages(['regex' => 'Use letters, digits, - or _ only.'])
                            ->unique(ignoreRecord: true)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : strtoupper(trim($state))),
                        Select::make('kind')
                            ->label('Outlet type')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'What the outlet is: a restaurant, a bar or room service.')
                            ->options(OutletKind::class)
                            ->default(OutletKind::Restaurant)
                            ->required(),
                        TextInput::make('sort')
                            ->label('Order in lists')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'Lower numbers come first wherever outlets are listed.')
                            ->integer()
                            ->default(0)
                            ->required(),
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->inline(false),
                        Select::make('default_stock_location_id')
                            ->label('Default stock location')
                            // Read from Inventory's table: core never uses a module's classes.
                            ->options(fn (?Outlet $record): array => DB::table('stock_locations')
                                ->where(fn (QueryBuilder $q): QueryBuilder => $q->where(fn (QueryBuilder $active): QueryBuilder => $active->where('is_active', true)->whereNull('deleted_at'))
                                    ->orWhere('id', $record?->default_stock_location_id))
                                ->orderBy('name')->pluck('name', 'id')->all())
                            ->placeholder('None')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'Stock for sales is taken from the kitchen or bar\'s own stock location, or from this one when it has none.')
                            ->visible(fn (): bool => Modules::enabled('Inventory'))
                            ->columnSpan(2),
                    ]),
                Section::make('Order types')
                    ->description('The tabs this outlet\'s POS shows, and the service charge on each. Saved with Save changes; terminals reload them straight away.')
                    ->icon(Heroicon::OutlinedSquares2x2)
                    ->columnSpanFull()
                    ->hiddenOn('create')
                    ->schema([
                        Repeater::make('order_types')
                            ->hiddenLabel()
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->table([
                                TableColumn::make('Order type')->alignment(Alignment::Start),
                                TableColumn::make('Shown on the POS')->alignment(Alignment::Center)->width('10rem'),
                                TableColumn::make('Service charge %')->width('11rem'),
                                TableColumn::make('Tab order')->width('8rem'),
                            ])
                            ->schema([
                                Hidden::make('id'),
                                Text::make(fn (Get $get): string => (string) $get('label'))
                                    ->weight(FontWeight::Medium),
                                Toggle::make('is_enabled')
                                    ->hiddenLabel(),
                                TextInput::make('service_charge_rate')
                                    ->hiddenLabel()
                                    ->numeric()
                                    ->minValue(0)
                                    ->maxValue(100)
                                    ->step(0.01)
                                    ->suffix('%')
                                    ->required()
                                    ->regex('/^\d{1,3}(\.\d{1,2})?$/')
                                    ->validationMessages(['regex' => 'Up to 2 decimals, e.g. 10 or 12.5.']),
                                TextInput::make('sort')
                                    ->hiddenLabel()
                                    ->integer()
                                    ->minValue(0)
                                    ->maxValue(99)
                                    ->required(),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (Outlet $record): string => $record->code),
                TextColumn::make('kind')
                    ->label('Outlet type')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('order_types_count')
                    ->label('Order types shown')
                    ->counts(['orderTypes' => fn (Builder $query): Builder => $query->where('is_enabled', true)])
                    ->badge()
                    ->color('primary'),
                TextColumn::make('terminals_count')
                    ->label('Terminals')
                    ->counts('terminals')
                    ->badge()
                    ->color('info'),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Outlet type')->options(OutletKind::class),
                TernaryFilter::make('terminals')
                    ->label('Terminals')
                    ->trueLabel('Has terminals')
                    ->falseLabel('No terminals')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->has('terminals'),
                        false: fn (Builder $query): Builder => $query->doesntHave('terminals'),
                    ),
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOutlets::route('/'),
            'create' => CreateOutlet::route('/create'),
            'edit' => EditOutlet::route('/{record}/edit'),
        ];
    }
}
