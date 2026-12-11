<?php

namespace App\Modules\Inventory\Filament\Resources\GoodsReceipts;

use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages\CreateGoodsReceipt;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages\EditGoodsReceipt;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages\ListGoodsReceipts;
use App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages\ViewGoodsReceipt;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\GoodsReceiptLine;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Menu\Models\TaxRate;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as EntryColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Inventory → Goods received (inventory-plan §5, §9.1): a draft GRN is typed in from the
 * supplier's delivery note, then posted, which adds the stock and updates the average cost
 * (SaveGoodsReceipt, PostGoodsReceipt). A posted or cancelled GRN opens read-only.
 */
class GoodsReceiptResource extends Resource
{
    protected static ?string $model = GoodsReceipt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Goods received';

    protected static ?string $modelLabel = 'goods receipt';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;

        return $schema
            ->components([
                Section::make('Delivery')
                    ->icon(Heroicon::OutlinedTruck)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->options(fn (?GoodsReceipt $record): array => Supplier::query()
                                ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($record?->supplier_id))
                                ->orderBy('name')->pluck('name', 'id')->all())
                            ->required()
                            ->columnSpan(2),
                        Select::make('stock_location_id')
                            ->label('Received at')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'The store the goods go into, usually the main store.')
                            ->options(fn (?GoodsReceipt $record): array => StockDocumentForm::locations($record?->stock_location_id))
                            ->default(fn (): ?string => StockLocation::query()->where('code', 'MAIN-STORE')->value('id'))
                            ->required()
                            ->columnSpan(2),
                        TextInput::make('supplier_invoice_no')
                            ->label('Invoice no.')
                            ->hintIcon($info, 'The number on the supplier\'s invoice or delivery note.')
                            ->maxLength(40),
                        DatePicker::make('invoice_date')
                            ->label('Invoice date')
                            ->native(false)
                            ->maxDate(now()),
                        TextInput::make('note')
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),
                Section::make('Items')
                    ->icon(Heroicon::OutlinedCube)
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('lines')
                            ->hiddenLabel()
                            ->addActionLabel('Add an item')
                            ->defaultItems(1)
                            ->reorderable(false)
                            ->table([
                                TableColumn::make('Item'),
                                TableColumn::make('Pack')->width('12rem'),
                                TableColumn::make('Qty')->width('7rem'),
                                TableColumn::make('Price per pack')->width('10rem'),
                                TableColumn::make('Tax')->width('10rem'),
                                TableColumn::make('Total before tax')->alignment(Alignment::End)->width('10rem'),
                            ])
                            ->schema([
                                StockDocumentForm::itemSelect()
                                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('tax_rate_id', $state === null ? null
                                        : StockItem::query()->whereKey($state)->value('purchase_tax_rate_id'))),
                                StockDocumentForm::packSelect(),
                                TextInput::make('qty')->hiddenLabel()->required()->numeric()->minValue(0.001),
                                TextInput::make('unit_price')->hiddenLabel()->required()->numeric()->minValue(0),
                                Select::make('tax_rate_id')
                                    ->hiddenLabel()
                                    ->placeholder('None')
                                    ->options(fn (): array => TaxRate::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                                Text::make(fn (Get $get): string => StockDocumentForm::lineTotal($get('qty'), $get('unit_price')))
                                    ->weight(FontWeight::Medium),
                            ]),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Delivery')
                    ->icon(Heroicon::OutlinedTruck)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        TextEntry::make('status')->badge(),
                        TextEntry::make('supplier.name')->label('Supplier')->columnSpan(2),
                        TextEntry::make('location.name')->label('Received at'),
                        TextEntry::make('supplier_invoice_no')->label('Invoice no.')->placeholder('–')->copyable(),
                        TextEntry::make('invoice_date')->label('Invoice date')->date('j M Y')->placeholder('–'),
                        TextEntry::make('creator.name')->label('Entered by'),
                        TextEntry::make('poster.name')->label('Posted by')->placeholder('–'),
                        TextEntry::make('posted_at')->label('Posted')->dateTime('j M Y, H:i')->placeholder('–'),
                        TextEntry::make('note')->placeholder('–')->columnSpan(3),
                    ]),
                Section::make('Items')
                    ->icon(Heroicon::OutlinedCube)
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->table([
                                EntryColumn::make('Item'),
                                EntryColumn::make('Qty'),
                                EntryColumn::make('Price per pack')->alignment(Alignment::End),
                                EntryColumn::make('Tax')->alignment(Alignment::End),
                                EntryColumn::make('Total before tax')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('stockItem.name')->weight(FontWeight::Medium),
                                TextEntry::make('qty')->state(fn (GoodsReceiptLine $record): string => StockDocumentForm::lineQuantity($record, 'qty')),
                                TextEntry::make('unit_price')->state(fn (GoodsReceiptLine $record): string => StockDocumentForm::money($record->unit_price)),
                                TextEntry::make('tax_amount')->state(fn (GoodsReceiptLine $record): string => StockDocumentForm::money($record->tax_amount)),
                                TextEntry::make('line_total')->state(fn (GoodsReceiptLine $record): string => StockDocumentForm::money($record->line_total)),
                            ]),
                        Text::make(fn (GoodsReceipt $record): string => 'Before tax '.StockDocumentForm::money($record->subtotal)
                            .'  ·  Tax '.StockDocumentForm::money($record->tax_amount).'  ·  Total '.StockDocumentForm::money($record->total))
                            ->weight(FontWeight::Bold),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['supplier', 'location', 'creator']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->copyable()
                    ->description(fn (GoodsReceipt $record): string => $record->supplier_invoice_no === null ? '' : "Invoice {$record->supplier_invoice_no}")
                    ->sortable(),
                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->weight(FontWeight::Medium)
                    ->description(fn (GoodsReceipt $record): string => "To {$record->location->name}"),
                TextColumn::make('invoice_date')->label('Invoice date')->date('j M Y')->placeholder('–')->sortable(),
                TextColumn::make('total')
                    ->state(fn (GoodsReceipt $record): string => StockDocumentForm::money($record->total))
                    ->description(fn (GoodsReceipt $record): string => 'Tax '.StockDocumentForm::money($record->tax_amount))
                    ->alignEnd(),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')
                    ->label('Entered')
                    ->dateTime('j M Y, H:i')
                    ->description(fn (GoodsReceipt $record): string => $record->creator->name ?? '')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(StockDocStatus::class),
                SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name'),
                StockDocumentForm::locationFilter('stock_location_id', 'Received at'),
                StockDocumentForm::userFilter('goods_receipts', 'created_by', 'Entered by'),
                StockDocumentForm::dateFilter('created_at', 'Entered'),
                StockDocumentForm::dateFilter('invoice_date', 'Invoice date'),
            ])
            ->recordActions([
                EditAction::make(),
                ViewAction::make()->icon(Heroicon::OutlinedEye)->hidden(fn (GoodsReceipt $record): bool => $record->status === StockDocStatus::Draft),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGoodsReceipts::route('/'),
            'create' => CreateGoodsReceipt::route('/create'),
            'view' => ViewGoodsReceipt::route('/{record}'),
            'edit' => EditGoodsReceipt::route('/{record}/edit'),
        ];
    }
}
