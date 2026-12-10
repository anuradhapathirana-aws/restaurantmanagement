<?php

namespace App\Modules\Inventory\Filament\Resources\StockAdjustments;

use App\Modules\Inventory\Enums\AdjustmentType;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages\EditStockAdjustment;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages\ListStockAdjustments;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockAdjustmentLine;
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
use Filament\Schemas\Components\Utilities\Get;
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
 * Admin → Inventory → Adjustments (inventory-plan §5, §9.1): opening stock, waste, staff meals,
 * damage, corrections and department issues at one location. A draft is posted
 * (SaveStockAdjustment, PostStockAdjustment); a posted or cancelled one opens read-only.
 */
class StockAdjustmentResource extends Resource
{
    protected static ?string $model = StockAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsVertical;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Adjustments';

    protected static ?string $modelLabel = 'adjustment';

    protected static ?int $navigationSort = 22;

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        $info = Heroicon::OutlinedInformationCircle;
        $type = fn (Get $get): ?AdjustmentType => $get('type') instanceof AdjustmentType ? $get('type') : AdjustmentType::tryFrom((string) $get('type'));

        return $schema
            ->components([
                Section::make('Adjustment')
                    ->icon(Heroicon::OutlinedAdjustmentsVertical)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        Select::make('type')
                            ->options(AdjustmentType::class)
                            ->default(fn (): string => AdjustmentType::tryFrom((string) request()->query('type'))->value ?? AdjustmentType::Waste->value)
                            ->hintIcon($info, 'Opening stock and a correction that adds may carry a cost; everything else goes out at the average cost.')
                            ->required()
                            ->columnSpan(2),
                        Select::make('stock_location_id')
                            ->label('Location')
                            ->options(fn (?StockAdjustment $record): array => StockDocumentForm::locations($record?->stock_location_id))
                            ->required()
                            ->columnSpan(2),
                        Select::make('department_id')
                            ->label('Issued to')
                            ->options(fn (): array => Department::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->visible(fn (Get $get): bool => $type($get) === AdjustmentType::DepartmentIssue)
                            ->required(fn (Get $get): bool => $type($get) === AdjustmentType::DepartmentIssue)
                            ->columnSpan(2),
                        TextInput::make('note')
                            ->label('Reason')
                            ->hintIcon($info, 'Why the stock changes, e.g. "Spoiled in the cold room power cut".')
                            ->required(fn (Get $get): bool => $type($get) !== AdjustmentType::Opening)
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
                                TableColumn::make('Qty')->width('8rem'),
                                TableColumn::make('Cost per pack')->width('10rem'),
                            ])
                            ->schema([
                                StockDocumentForm::itemSelect('is_count_default'),
                                StockDocumentForm::packSelect(),
                                TextInput::make('qty')
                                    ->hiddenLabel()
                                    ->required()
                                    ->numeric()
                                    ->placeholder(fn (Get $get): string => $type($get) === AdjustmentType::Correction ? '−2 or 5' : ''),
                                TextInput::make('unit_cost')
                                    ->hiddenLabel()
                                    ->numeric()
                                    ->minValue(0)
                                    ->disabled(fn (Get $get): bool => ! in_array($type($get), [AdjustmentType::Opening, AdjustmentType::Correction], true))
                                    ->required(fn (Get $get): bool => $type($get) === AdjustmentType::Opening)
                                    ->placeholder(fn (Get $get): string => $type($get) === AdjustmentType::Opening ? '' : 'Average cost'),
                            ]),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Adjustment')
                    ->icon(Heroicon::OutlinedAdjustmentsVertical)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        TextEntry::make('status')->badge(),
                        TextEntry::make('type')->badge(),
                        TextEntry::make('location.name')->label('Location'),
                        TextEntry::make('department.name')->label('Issued to')->placeholder('–'),
                        TextEntry::make('creator.name')->label('Entered by'),
                        TextEntry::make('poster.name')->label('Posted by')->placeholder('–'),
                        TextEntry::make('posted_at')->label('Posted')->dateTime('j M Y, H:i')->placeholder('–'),
                        TextEntry::make('approval.approvedBy.name')->label('Approved by')->placeholder('–'),
                        TextEntry::make('approval.reason_text')->label('Why')->placeholder('–')->columnSpan(5),
                        TextEntry::make('note')->label('Reason')->placeholder('–')->columnSpanFull(),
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
                                EntryColumn::make('Cost per pack')->alignment(Alignment::End),
                            ])
                            ->schema([
                                TextEntry::make('stockItem.name')->weight(FontWeight::Medium),
                                TextEntry::make('qty')->state(fn (StockAdjustmentLine $record): string => StockDocumentForm::lineQuantity($record, 'qty')),
                                TextEntry::make('unit_cost')
                                    ->state(fn (StockAdjustmentLine $record): string => $record->unit_cost === null ? 'Average cost' : StockDocumentForm::money($record->unit_cost)),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['location', 'department', 'creator']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->fontFamily('mono')
                    ->weight(FontWeight::Medium)
                    ->copyable()
                    ->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('location.name')
                    ->label('Location')
                    ->description(fn (StockAdjustment $record): string => $record->department === null ? '' : "To {$record->department->name}"),
                TextColumn::make('note')
                    ->label('Reason')
                    ->limit(40)
                    ->tooltip(fn (StockAdjustment $record): ?string => $record->note)
                    ->placeholder('–'),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')
                    ->label('Entered')
                    ->dateTime('j M Y, H:i')
                    ->description(fn (StockAdjustment $record): string => $record->creator->name ?? '')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(StockDocStatus::class),
                SelectFilter::make('type')->options(AdjustmentType::class),
                StockDocumentForm::locationFilter('stock_location_id', 'Location'),
                SelectFilter::make('department_id')->label('Issued to')->relationship('department', 'name'),
                StockDocumentForm::userFilter('stock_adjustments', 'created_by', 'Entered by'),
                StockDocumentForm::dateFilter('created_at', 'Entered'),
            ])
            ->recordActions([
                EditAction::make(),
                ViewAction::make()->icon(Heroicon::OutlinedEye)->hidden(fn (StockAdjustment $record): bool => $record->status === StockDocStatus::Draft),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockAdjustments::route('/'),
            'create' => CreateStockAdjustment::route('/create'),
            'view' => ViewStockAdjustment::route('/{record}'),
            'edit' => EditStockAdjustment::route('/{record}/edit'),
        ];
    }
}
