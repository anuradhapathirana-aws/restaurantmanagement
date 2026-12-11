<?php

namespace App\Modules\Inventory\Filament\Resources\StockItems;

use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Filament\Resources\StockItems\Pages\CreateStockItem;
use App\Modules\Inventory\Filament\Resources\StockItems\Pages\EditStockItem;
use App\Modules\Inventory\Filament\Resources\StockItems\Pages\ListStockItems;
use App\Modules\Inventory\Filament\Resources\StockItems\Pages\StockItemCard;
use App\Modules\Inventory\Filament\Resources\StockItems\Pages\StockItemForm;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Inventory\Support\StockReports;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\TaxRate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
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
 * Admin → Inventory → Stock items (inventory-plan §3, §9.1): the item, its packs and barcodes,
 * and its settings per location, saved together by SaveStockItem. The stock card (the item's
 * ledger) is a second tab above the item (StockItemCard).
 */
class StockItemResource extends Resource
{
    protected static ?string $model = StockItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock items';

    protected static ?string $modelLabel = 'stock item';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;
        $quantity = fn (string $name): TextInput => TextInput::make($name)->hiddenLabel()->numeric()->minValue(0);

        return $schema
            ->components([
                Tabs::make('stock_item')
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('General')
                            ->icon(Heroicon::OutlinedCube)
                            ->columns(6)
                            ->schema([
                                TextInput::make('code')
                                    ->hintIcon($info, 'Your own short code, e.g. BEV-LION625.')
                                    ->required()
                                    ->maxLength(20),
                                TextInput::make('name')
                                    ->required()
                                    ->maxLength(120)
                                    ->columnSpan(3),
                                Select::make('stock_category_id')
                                    ->label('Category')
                                    ->options(fn (?StockItem $record): array => StockCategory::query()
                                        ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->stock_category_id))
                                        ->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                                    ->required()
                                    ->columnSpan(2),
                                Select::make('kind')
                                    ->options(StockItemKind::class)
                                    ->default(StockItemKind::Ingredient)
                                    ->hintIcon($info, 'Retail items are sold as they are (a bottle of beer) and are kept in pcs.')
                                    ->required()
                                    ->columnSpan(2),
                                Select::make('base_unit_id')
                                    ->label('Stock unit')
                                    ->options(fn (): array => Unit::query()->where('is_base', true)->orderBy('dimension')->get()
                                        ->mapWithKeys(fn (Unit $u): array => [$u->getKey() => "{$u->code} ({$u->name})"])->all())
                                    ->hintIcon($info, 'The unit stock is counted in: g, ml or pcs. Packs convert to it.')
                                    ->required(),
                                TextInput::make('barcode')
                                    ->hintIcon($info, 'Optional: the barcode on one unit. Packs have their own.')
                                    ->regex('/^\d{8,14}$/')
                                    ->validationMessages(['regex' => 'A barcode has 8 to 14 digits.'])
                                    ->maxLength(14)
                                    ->columnSpan(2),
                                Select::make('purchase_tax_rate_id')
                                    ->label('Purchase tax')
                                    ->hintIcon($info, 'The tax suppliers charge on this item. Goods received fill it in.')
                                    ->placeholder('None')
                                    ->options(fn (): array => TaxRate::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                                    ->columnSpan(2),
                                TextInput::make('shelf_life_days')
                                    ->label('Keeps for (days)')
                                    ->hintIcon($info, 'How many days it stays good after it is received. Optional.')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(3650),
                                Toggle::make('is_active')
                                    ->label('Active')
                                    ->default(true)
                                    ->inline(false),
                            ]),
                        Tab::make('Packs & barcodes')
                            ->icon(Heroicon::OutlinedArchiveBox)
                            ->schema([
                                Repeater::make('packs')
                                    ->hiddenLabel()
                                    ->addActionLabel('Add a pack')
                                    ->defaultItems(0)
                                    ->reorderable(false)
                                    ->table([
                                        TableColumn::make('Pack'),
                                        TableColumn::make('Base units in it')->width('12rem'),
                                        TableColumn::make('Barcode')->width('14rem'),
                                        TableColumn::make('Usually bought in')->alignment(Alignment::Center)->width('10rem'),
                                        TableColumn::make('Usually counted in')->alignment(Alignment::Center)->width('10rem'),
                                    ])
                                    ->schema([
                                        Hidden::make('id'),
                                        TextInput::make('label')->hiddenLabel()->placeholder('Case 12')->required()->maxLength(40),
                                        TextInput::make('factor_to_base')->hiddenLabel()->required()->numeric()->minValue(0.001),
                                        TextInput::make('barcode')
                                            ->hiddenLabel()
                                            ->regex('/^\d{8,14}$/')
                                            ->validationMessages(['regex' => 'A barcode has 8 to 14 digits.'])
                                            ->maxLength(14),
                                        Toggle::make('is_purchase_default')->hiddenLabel(),
                                        Toggle::make('is_count_default')->hiddenLabel(),
                                    ]),
                            ]),
                        Tab::make('Locations & levels')
                            ->icon(Heroicon::OutlinedBuildingStorefront)
                            ->schema([
                                Repeater::make('locations')
                                    ->hiddenLabel()
                                    ->default(fn (): array => StockItemForm::locationRows(null))
                                    ->addable(false)
                                    ->deletable(false)
                                    ->reorderable(false)
                                    ->table([
                                        TableColumn::make('Location'),
                                        TableColumn::make('On hand')->width('9rem'),
                                        TableColumn::make('Stocked here')->alignment(Alignment::Center)->width('8rem'),
                                        TableColumn::make('Par level')->width('9rem'),
                                        TableColumn::make('Reorder at')->width('9rem'),
                                        TableColumn::make('Reorder qty')->width('9rem'),
                                        TableColumn::make('Shelf / bin')->width('9rem'),
                                    ])
                                    ->schema([
                                        Hidden::make('stock_location_id'),
                                        Text::make(fn (Get $get): string => (string) $get('location_name'))->weight(FontWeight::Medium),
                                        Text::make(fn (Get $get): string => (string) $get('on_hand'))->color('gray'),
                                        Toggle::make('is_stocked')->hiddenLabel(),
                                        $quantity('par_level'),
                                        $quantity('reorder_level'),
                                        $quantity('reorder_qty'),
                                        TextInput::make('bin')->hiddenLabel()->maxLength(20),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['category', 'baseUnit'])->withSum('levels', 'on_hand'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->copyable()
                    ->sortable(),
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->description(fn (StockItem $record): string => $record->category->name ?? '')
                    ->sortable(),
                TextColumn::make('kind')
                    ->badge()
                    ->icon(fn (StockItemKind $state): Heroicon => match ($state) {
                        StockItemKind::Ingredient => Heroicon::OutlinedFire,
                        StockItemKind::Retail => Heroicon::OutlinedShoppingBag,
                        StockItemKind::Prep => Heroicon::OutlinedBeaker,
                        StockItemKind::Consumable => Heroicon::OutlinedSparkles,
                        StockItemKind::Packaging => Heroicon::OutlinedArchiveBox,
                    })
                    ->color(fn (StockItemKind $state): string => match ($state) {
                        StockItemKind::Retail => 'primary',
                        StockItemKind::Ingredient => 'warning',
                        StockItemKind::Prep => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('levels_sum_on_hand')
                    ->label('On hand')
                    ->state(fn (StockItem $record): string => StockLedger::trim((string) ($record->getAttribute('levels_sum_on_hand') ?? '0')).' '.$record->baseUnit->code)
                    ->color(fn (StockItem $record): string => (float) ($record->getAttribute('levels_sum_on_hand') ?? 0) < 0 ? 'danger' : 'gray')
                    ->alignEnd(),
                TextColumn::make('avg_cost')
                    ->label('Average cost')
                    ->state(fn (StockItem $record): string => SaveThroughAction::currency().' '.number_format((float) $record->avg_cost, 2).' / '.$record->baseUnit->code)
                    ->tooltip('Weighted average cost of one base unit, across all locations.')
                    ->alignEnd(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('stock_category_id')->label('Category')->relationship('category', 'name'),
                SelectFilter::make('kind')->options(StockItemKind::class),
                SelectFilter::make('location')
                    ->label('Stocked at')
                    ->options(fn (): array => StockLocation::query()->orderBy('code')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('locationSettings', fn (Builder $q): Builder => $q->where('stock_location_id', $data['value'])->where('is_stocked', true))
                        : $query),
                TernaryFilter::make('low_stock')
                    ->label('Low stock')
                    ->trueLabel('At or below the reorder level')
                    ->falseLabel('Above the reorder level')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereExists(StockReports::belowReorderLevel(...)),
                        false: fn (Builder $query): Builder => $query->whereNotExists(StockReports::belowReorderLevel(...)),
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
                Action::make('card')
                    ->label('Stock card')
                    ->icon(Heroicon::OutlinedQueueList)
                    ->url(fn (StockItem $record): string => self::getUrl('card', ['record' => $record])),
            ]);
    }

    /** Details (the form) and Stock card (the ledger) as tabs above an item. */
    public static function getRecordSubNavigation(Page $page): array
    {
        return $page->generateNavigationItems([EditStockItem::class, StockItemCard::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockItems::route('/'),
            'create' => CreateStockItem::route('/create'),
            'edit' => EditStockItem::route('/{record}/edit'),
            'card' => StockItemCard::route('/{record}/card'),
        ];
    }
}
