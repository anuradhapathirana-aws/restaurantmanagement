<?php

namespace App\Modules\Inventory\Filament\Resources\StockItems\Pages;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Filament\StockMovementColumns;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockLedger;
use BackedEnum;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Inventory → Stock items → an item → Stock card (inventory-plan §9.1): the item's ledger, newest
 * first, with the balance at each location after every movement. The balance is worked out over
 * the whole ledger, so a date filter doesn't change it.
 */
class StockItemCard extends ManageRelatedRecords
{
    protected static string $resource = StockItemResource::class;

    protected static string $relationship = 'movements';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $navigationLabel = 'Stock card';

    protected static ?string $breadcrumb = 'Stock card';

    public function getTitle(): string|Htmlable
    {
        /** @var StockItem $item */
        $item = $this->getOwnerRecord();

        return "Stock card: {$item->name}";
    }

    public function table(Table $table): Table
    {
        /** @var StockItem $item */
        $item = $this->getOwnerRecord();

        return $table
            ->heading(null)
            ->description(fn (): string => self::onHand($item))
            ->modifyQueryUsing(fn (Builder $query): Builder => StockMovementColumns::eagerLoad($query->fromSub(
                StockMovement::query()->where('stock_item_id', $item->getKey())->select('stock_movements.*')
                    ->selectRaw('SUM(quantity) OVER (PARTITION BY stock_location_id ORDER BY occurred_at, id) AS balance'),
                'stock_movements',
            )))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('occurred_at')->orderByDesc('id'))
            ->columns([
                StockMovementColumns::when(),
                StockMovementColumns::type(),
                StockMovementColumns::location(),
                StockMovementColumns::quantity(),
                TextColumn::make('balance')
                    ->label('Balance there')
                    ->state(fn (StockMovement $record): string => StockLedger::trim((string) $record->getAttribute('balance')).' '.$item->baseUnit->code)
                    ->weight(FontWeight::Medium)
                    ->alignEnd(),
                StockMovementColumns::value(),
                StockMovementColumns::by(),
            ])
            ->filters([
                StockDocumentForm::locationFilter('stock_location_id', 'Location'),
                SelectFilter::make('type')->label('What')->options(StockMovementType::class)->multiple(),
                StockDocumentForm::userFilter('stock_movements', 'created_by', 'By'),
                StockDocumentForm::dateFilter('business_date', 'Business day'),
            ]);
    }

    /** "On hand: Bar 30 pcs · Main store 120 pcs" for the table's description. */
    private static function onHand(StockItem $item): string
    {
        $levels = StockLevel::query()->with('location')->where('stock_item_id', $item->getKey())->where('on_hand', '<>', 0)->get()
            ->sortBy(fn (StockLevel $level): string => $level->location->code)
            ->map(fn (StockLevel $level): string => $level->location->name.' '.StockLedger::trim($level->on_hand).' '.$item->baseUnit->code);

        return $levels->isEmpty() ? 'Nothing on hand' : 'On hand: '.$levels->implode(' · ');
    }
}
