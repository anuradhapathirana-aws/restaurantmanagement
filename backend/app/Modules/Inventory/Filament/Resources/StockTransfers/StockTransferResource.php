<?php

namespace App\Modules\Inventory\Filament\Resources\StockTransfers;

use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Filament\Resources\StockTransfers\Pages\CreateStockTransfer;
use App\Modules\Inventory\Filament\Resources\StockTransfers\Pages\EditStockTransfer;
use App\Modules\Inventory\Filament\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Modules\Inventory\Filament\Resources\StockTransfers\Pages\ViewStockTransfer;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\StockTransferLine;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn as EntryColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Admin → Inventory → Transfers (inventory-plan §5, §9.1): stock asked for and moved between
 * locations, e.g. main store → bar. A request can be changed until it is sent; sending takes the
 * stock out of the source, receiving puts it into the target (SaveStockTransfer,
 * SendStockTransfer, ReceiveStockTransfer).
 */
class StockTransferResource extends Resource
{
    protected static ?string $model = StockTransfer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Transfers';

    protected static ?string $modelLabel = 'transfer';

    protected static ?int $navigationSort = 21;

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Transfer')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        Select::make('from_location_id')
                            ->label('From')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'The location that sends the stock.')
                            ->options(fn (?StockTransfer $record): array => StockDocumentForm::locations($record?->from_location_id))
                            ->default(fn (): ?string => StockLocation::query()->where('code', 'MAIN-STORE')->value('id'))
                            ->required()
                            ->columnSpan(2),
                        Select::make('to_location_id')
                            ->label('To')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, 'The location that receives it, e.g. the kitchen.')
                            ->options(fn (?StockTransfer $record): array => StockDocumentForm::locations($record?->to_location_id))
                            ->required()
                            ->different('from_location_id')
                            ->validationMessages(['different' => 'Stock can\'t be transferred to the location it comes from.'])
                            ->columnSpan(2),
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
                                TableColumn::make('Qty asked for')->width('9rem'),
                            ])
                            ->schema([
                                StockDocumentForm::itemSelect(),
                                StockDocumentForm::packSelect(),
                                TextInput::make('qty_requested')->hiddenLabel()->required()->numeric()->minValue(0.001),
                            ]),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Transfer')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        TextEntry::make('status')->badge(),
                        TextEntry::make('fromLocation.name')->label('From'),
                        TextEntry::make('toLocation.name')->label('To'),
                        TextEntry::make('requester.name')->label('Asked by')->placeholder('–'),
                        TextEntry::make('sent_at')
                            ->label('Sent')
                            ->dateTime('j M Y, H:i')
                            ->placeholder('–')
                            ->hint(fn (StockTransfer $record): ?string => $record->sender?->name),
                        TextEntry::make('received_at')
                            ->label('Received')
                            ->dateTime('j M Y, H:i')
                            ->placeholder('–')
                            ->hint(fn (StockTransfer $record): ?string => $record->receiver?->name),
                        TextEntry::make('note')->placeholder('–')->columnSpanFull(),
                    ]),
                Section::make('Items')
                    ->icon(Heroicon::OutlinedCube)
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('lines')
                            ->hiddenLabel()
                            ->table([
                                EntryColumn::make('Item'),
                                EntryColumn::make('Asked for'),
                                EntryColumn::make('Sent'),
                                EntryColumn::make('Received'),
                            ])
                            ->schema([
                                TextEntry::make('stockItem.name')->weight(FontWeight::Medium),
                                TextEntry::make('qty_requested')->state(fn (StockTransferLine $record): string => StockDocumentForm::lineQuantity($record, 'qty_requested')),
                                TextEntry::make('qty_sent')->state(fn (StockTransferLine $record): string => StockDocumentForm::lineQuantity($record, 'qty_sent')),
                                TextEntry::make('qty_received')
                                    ->state(fn (StockTransferLine $record): string => StockDocumentForm::lineQuantity($record, 'qty_received'))
                                    ->color(fn (StockTransferLine $record): ?string => $record->qty_received !== null && $record->qty_received !== $record->qty_sent ? 'danger' : null),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['fromLocation', 'toLocation', 'requester'])->withCount('lines'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->copyable()
                    ->description(fn (StockTransfer $record): string => $record->getAttribute('lines_count').' '.str('item')->plural((int) $record->getAttribute('lines_count')))
                    ->sortable(),
                TextColumn::make('fromLocation.name')
                    ->label('From → to')
                    ->weight(FontWeight::Medium)
                    ->formatStateUsing(fn (StockTransfer $record): string => "{$record->fromLocation->name} → {$record->toLocation->name}"),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')
                    ->label('Asked for')
                    ->dateTime('j M Y, H:i')
                    ->description(fn (StockTransfer $record): string => $record->requester->name ?? '')
                    ->sortable(),
                TextColumn::make('sent_at')->label('Sent')->dateTime('j M Y, H:i')->placeholder('–')->sortable(),
                TextColumn::make('received_at')->label('Received')->dateTime('j M Y, H:i')->placeholder('–')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(TransferStatus::class),
                StockDocumentForm::locationFilter('from_location_id', 'From'),
                StockDocumentForm::locationFilter('to_location_id', 'To'),
                StockDocumentForm::userFilter('stock_transfers', 'requested_by', 'Asked by'),
                StockDocumentForm::dateFilter('created_at', 'Asked for'),
            ])
            ->recordActions([
                EditAction::make(),
                ViewAction::make()->icon(Heroicon::OutlinedEye)->hidden(fn (StockTransfer $record): bool => $record->status === TransferStatus::Requested),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockTransfers::route('/'),
            'create' => CreateStockTransfer::route('/create'),
            'view' => ViewStockTransfer::route('/{record}'),
            'edit' => EditStockTransfer::route('/{record}/edit'),
        ];
    }
}
