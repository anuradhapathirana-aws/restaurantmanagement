<?php

namespace App\Modules\Inventory\Filament\Resources\StockCounts;

use App\Modules\Inventory\Actions\PostStockCount;
use App\Modules\Inventory\Enums\CountScope;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Filament\Resources\StockCounts\Pages\CreateStockCount;
use App\Modules\Inventory\Filament\Resources\StockCounts\Pages\EditStockCount;
use App\Modules\Inventory\Filament\Resources\StockCounts\Pages\ListStockCounts;
use App\Modules\Inventory\Filament\Resources\StockCounts\Pages\ViewStockCount;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockCountLine;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Support\StockLedger;
use BackedEnum;
use Brick\Math\BigDecimal;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as EntryColumn;
use Filament\Infolists\Components\TextEntry;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Inventory → Stock counts (inventory-plan §5, §9.1): start a count (the expected
 * quantities are frozen now), type in what is on the shelves, finish counting, check the
 * differences (biggest value first), then post them, with a manager's PIN when they are worth
 * more than inventory.count_approval_threshold (F14 D1).
 */
class StockCountResource extends Resource
{
    protected static ?string $model = StockCount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Stock counts';

    protected static ?string $modelLabel = 'stock count';

    protected static ?int $navigationSort = 23;

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;
        $scope = fn (Get $get): ?CountScope => $get('scope') instanceof CountScope ? $get('scope') : CountScope::tryFrom((string) $get('scope'));

        return $schema
            ->components([
                Section::make('What to count')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->columnSpanFull()
                    ->columns(6)
                    ->visibleOn('create')
                    ->schema([
                        Select::make('stock_location_id')
                            ->label('Location')
                            ->options(fn (): array => StockDocumentForm::locations())
                            ->required()
                            ->columnSpan(2),
                        Select::make('scope')
                            ->label('Count')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'Count everything at the location, one category, or only the items you choose.')
                            ->options(CountScope::class)
                            ->default(CountScope::Full->value)
                            ->required()
                            ->columnSpan(2),
                        Toggle::make('blind')
                            ->label('Blind count')
                            ->hintIcon($info, 'Hides what the system expects, so people count what is really there.')
                            ->inline(false)
                            ->columnSpan(2),
                        Select::make('stock_category_id')
                            ->label('Category')
                            ->options(fn (): array => StockCategory::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->pluck('name', 'id')->all())
                            ->visible(fn (Get $get): bool => $scope($get) === CountScope::Category)
                            ->required(fn (Get $get): bool => $scope($get) === CountScope::Category)
                            ->columnSpan(2),
                        Select::make('stock_item_ids')
                            ->label('Items')
                            ->multiple()
                            ->options(fn (): array => StockItem::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
                                ->mapWithKeys(fn (StockItem $item): array => [$item->getKey() => "{$item->name} ({$item->code})"])->all())
                            ->visible(fn (Get $get): bool => $scope($get) === CountScope::Selected)
                            ->required(fn (Get $get): bool => $scope($get) === CountScope::Selected)
                            ->columnSpanFull(),
                    ]),
                Section::make('Counted')
                    ->icon(Heroicon::OutlinedCube)
                    ->description('Type what is on the shelf, in the unit shown. Leave a line empty until it is counted; enter 0 where none were found.')
                    ->columnSpanFull()
                    ->hiddenOn('create')
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->table([
                                TableColumn::make('Item'),
                                TableColumn::make('Expected')->alignment(Alignment::End)->width('10rem'),
                                TableColumn::make('Counted')->width('10rem'),
                                TableColumn::make('Unit')->width('5rem'),
                            ])
                            ->schema([
                                Hidden::make('id'),
                                Text::make(fn (Get $get): string => (string) $get('item'))->weight(FontWeight::Medium),
                                Text::make(fn (Get $get): string => (string) $get('expected'))->color('gray'),
                                TextInput::make('counted_qty')->hiddenLabel()->numeric()->minValue(0),
                                Text::make(fn (Get $get): string => (string) $get('unit'))->color('gray'),
                            ]),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Count')
                    ->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        TextEntry::make('status')->badge(),
                        TextEntry::make('location.name')->label('Location'),
                        TextEntry::make('scope')
                            ->label('Count')
                            ->formatStateUsing(fn (StockCount $record): string => $record->scope === CountScope::Category
                                ? "Category: {$record->category?->name}" : $record->scope->getLabel()),
                        IconEntry::make('blind')->label('Blind')->boolean(),
                        TextEntry::make('snapshot_at')->label('Expected as at')->dateTime('j M Y, H:i'),
                        TextEntry::make('creator.name')->label('Started by'),
                        TextEntry::make('poster.name')->label('Posted by')->placeholder('–'),
                        TextEntry::make('posted_at')->label('Posted')->dateTime('j M Y, H:i')->placeholder('–'),
                        TextEntry::make('approval.approvedBy.name')->label('Approved by')->placeholder('–'),
                        TextEntry::make('approval.reason_text')->label('Why')->placeholder('–')->columnSpan(3),
                    ]),
                Section::make('Differences')
                    ->icon(Heroicon::OutlinedScale)
                    ->description('Biggest difference in value first. Value is at the average cost.')
                    ->columnSpanFull()
                    ->schema([
                        Text::make(fn (StockCount $record): string => 'Worth '.StockDocumentForm::money(PostStockCount::value($record))
                            .' in differences  ·  net '.StockDocumentForm::money((string) BigDecimal::of((string) ($record->lines()->sum('variance_cost') ?: '0'))->toScale(2)))
                            ->weight(FontWeight::Bold),
                        RepeatableEntry::make('reviewLines')
                            ->hiddenLabel()
                            ->table([
                                EntryColumn::make('Item'),
                                EntryColumn::make('Expected')->alignment(Alignment::End),
                                EntryColumn::make('Counted')->alignment(Alignment::End),
                                EntryColumn::make('Difference')->alignment(Alignment::End),
                                EntryColumn::make('Value')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('stockItem.name')->weight(FontWeight::Medium),
                                TextEntry::make('expected_qty')->state(fn (StockCountLine $record): string => self::qty($record, $record->expected_qty)),
                                TextEntry::make('counted_qty')->state(fn (StockCountLine $record): string => self::qty($record, $record->counted_qty)),
                                TextEntry::make('variance_qty')
                                    ->state(fn (StockCountLine $record): string => self::qty($record, $record->variance_qty, signed: true))
                                    ->color(fn (StockCountLine $record): ?string => self::tone($record->variance_qty)),
                                TextEntry::make('variance_cost')
                                    ->state(fn (StockCountLine $record): string => $record->variance_cost === null ? '–' : StockDocumentForm::money($record->variance_cost))
                                    ->color(fn (StockCountLine $record): ?string => self::tone($record->variance_cost)),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['location', 'category', 'creator'])->withCount('lines'))
            ->defaultSort('snapshot_at', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->copyable()
                    ->description(fn (StockCount $record): string => $record->getAttribute('lines_count').' '.str('item')->plural((int) $record->getAttribute('lines_count')))
                    ->sortable(),
                TextColumn::make('location.name')
                    ->label('Location')
                    ->weight(FontWeight::Medium)
                    ->description(fn (StockCount $record): string => $record->scope === CountScope::Category ? "Category: {$record->category?->name}" : $record->scope->getLabel()),
                IconColumn::make('blind')->label('Blind')->boolean(),
                TextColumn::make('status')->badge(),
                TextColumn::make('snapshot_at')
                    ->label('Started')
                    ->dateTime('j M Y, H:i')
                    ->description(fn (StockCount $record): string => $record->creator->name ?? '')
                    ->sortable(),
                TextColumn::make('posted_at')->label('Posted')->dateTime('j M Y, H:i')->placeholder('–')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(CountStatus::class),
                StockDocumentForm::locationFilter('stock_location_id', 'Location'),
                SelectFilter::make('scope')->label('Count')->options(CountScope::class),
                StockDocumentForm::userFilter('stock_counts', 'created_by', 'Started by'),
                StockDocumentForm::dateFilter('snapshot_at', 'Started'),
            ])
            ->recordActions([
                EditAction::make()->label('Count'),
                ViewAction::make()->icon(Heroicon::OutlinedEye)->hidden(fn (StockCount $record): bool => $record->status === CountStatus::Counting),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockCounts::route('/'),
            'create' => CreateStockCount::route('/create'),
            'view' => ViewStockCount::route('/{record}'),
            'edit' => EditStockCount::route('/{record}/edit'),
        ];
    }

    private static function qty(StockCountLine $line, ?string $qty, bool $signed = false): string
    {
        if ($qty === null) {
            return '–';
        }
        $sign = $signed && BigDecimal::of($qty)->isPositive() ? '+' : '';

        return $sign.StockLedger::trim($qty).' '.$line->stockItem->baseUnit->code;
    }

    private static function tone(?string $value): ?string
    {
        if ($value === null || BigDecimal::of($value)->isZero()) {
            return null;
        }

        return BigDecimal::of($value)->isNegative() ? 'danger' : 'success';
    }
}
