<?php

namespace App\Modules\Inventory\Filament\Clusters\StockReports\Pages;

use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Filament\StockReportPage;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Inventory\Support\StockReports;
use BackedEnum;
use Brick\Math\BigDecimal;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Inventory → Reports → Stock on hand (inventory-plan §9.1): what each location holds now and
 * what it is worth at average cost (the valuation). The table's description adds up the rows shown.
 */
class StockOnHand extends StockReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $navigationLabel = 'Stock on hand';

    protected static ?string $title = 'Stock on hand';

    protected static ?string $slug = 'stock-on-hand';

    protected static ?int $navigationSort = 1;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => StockLevel::query()
                ->join('stock_items as si', 'si.id', '=', 'stock_levels.stock_item_id')
                ->whereNull('si.deleted_at')
                ->select('stock_levels.*')
                ->selectRaw(StockReports::LEVEL_VALUE.' AS stock_value')
                ->with(['stockItem.baseUnit', 'stockItem.category', 'location']))
            ->description(fn (): string => 'Total '.StockDocumentForm::money($this->totalValue()).', at average cost')
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('si.name')->orderBy('stock_levels.stock_location_id'))
            ->recordUrl(fn (StockLevel $record): string => StockItemResource::getUrl('card', ['record' => $record->stock_item_id]))
            ->columns([
                TextColumn::make('stockItem.name')
                    ->label('Item')
                    ->weight(FontWeight::Medium)
                    ->description(fn (StockLevel $record): string => $record->stockItem->code.' · '.$record->stockItem->category->name),
                TextColumn::make('location.name')->label('Location'),
                TextColumn::make('on_hand')
                    ->label('On hand')
                    ->state(fn (StockLevel $record): string => StockLedger::trim($record->on_hand).' '.$record->stockItem->baseUnit->code)
                    ->color(fn (StockLevel $record): string => BigDecimal::of($record->on_hand)->isNegative() ? 'danger' : 'gray')
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('avg_cost')
                    ->label('Average cost')
                    ->state(fn (StockLevel $record): string => StockDocumentForm::money($record->stockItem->avg_cost).' / '.$record->stockItem->baseUnit->code)
                    ->alignEnd(),
                TextColumn::make('stock_value')
                    ->label('Value')
                    ->state(fn (StockLevel $record): string => StockDocumentForm::money((string) $record->getAttribute('stock_value')))
                    ->weight(FontWeight::Medium)
                    ->sortable()
                    ->alignEnd(),
            ])
            ->filters([
                StockDocumentForm::locationFilter('stock_location_id', 'Location'),
                SelectFilter::make('category')
                    ->label('Category')
                    ->options(fn (): array => StockCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->where('si.stock_category_id', $data['value']) : $query),
                SelectFilter::make('kind')
                    ->options(StockItemKind::class)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->where('si.kind', $data['value']) : $query),
                TernaryFilter::make('held')
                    ->label('Stock')
                    ->trueLabel('Some on hand (not zero)')
                    ->falseLabel('None on hand')
                    ->default(true)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('stock_levels.on_hand', '<>', 0),
                        false: fn (Builder $query): Builder => $query->where('stock_levels.on_hand', 0),
                    ),
                TernaryFilter::make('active')
                    ->label('Active item')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('si.is_active', true),
                        false: fn (Builder $query): Builder => $query->where('si.is_active', false),
                    ),
            ]);
    }

    private function totalValue(): string
    {
        $query = $this->getFilteredTableQuery();

        return $query === null ? '0' : (string) DB::query()->fromSub($query->toBase()->reorder(), 'rows')->selectRaw('COALESCE(SUM(stock_value), 0) AS total')->value('total');
    }

    protected function csvColumns(): array
    {
        $columns = [
            'Item code' => fn (StockLevel $r): string => $r->stockItem->code,
            'Item' => fn (StockLevel $r): string => $r->stockItem->name,
            'Category' => fn (StockLevel $r): string => $r->stockItem->category->name,
            'Location' => fn (StockLevel $r): string => $r->location->name,
            'On hand' => fn (StockLevel $r): string => StockLedger::trim($r->on_hand),
            'Unit' => fn (StockLevel $r): string => $r->stockItem->baseUnit->code,
            'Average cost' => fn (StockLevel $r): string => $r->stockItem->avg_cost,
            'Value' => fn (StockLevel $r): string => (string) $r->getAttribute('stock_value'),
        ];

        return $columns;
    }
}
