<?php

namespace App\Modules\Inventory\Filament\Clusters\StockReports\Pages;

use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Filament\StockReportPage;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockItemLocation;
use App\Modules\Inventory\Support\StockLedger;
use BackedEnum;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Inventory → Reports → Reorder list (inventory-plan §9.1): every active item at or below its
 * reorder level where it is stocked, with how much to order: the reorder quantity, else up to
 * the par level. Purchase orders built from it come with F16.
 */
class ReorderList extends StockReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?string $navigationLabel = 'Reorder list';

    protected static ?string $title = 'Reorder list';

    protected static ?string $slug = 'reorder-list';

    protected static ?int $navigationSort = 4;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => StockItemLocation::query()
                ->join('stock_items as si', 'si.id', '=', 'stock_item_locations.stock_item_id')
                ->leftJoin('stock_levels as sl', fn ($join) => $join->on('sl.stock_item_id', '=', 'stock_item_locations.stock_item_id')
                    ->on('sl.stock_location_id', '=', 'stock_item_locations.stock_location_id'))
                ->whereNull('si.deleted_at')->where('si.is_active', true)
                ->where('stock_item_locations.is_stocked', true)
                ->whereNotNull('stock_item_locations.reorder_level')
                ->whereRaw('COALESCE(sl.on_hand, 0) <= stock_item_locations.reorder_level')
                ->select('stock_item_locations.*')
                ->selectRaw('COALESCE(sl.on_hand, 0) AS on_hand')
                ->with(['stockItem.baseUnit', 'stockItem.category', 'location']))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('si.name')->orderBy('stock_item_locations.stock_location_id'))
            ->recordUrl(fn (StockItemLocation $record): string => StockItemResource::getUrl('edit', ['record' => $record->stock_item_id]))
            ->columns([
                TextColumn::make('stockItem.name')
                    ->label('Item')
                    ->weight(FontWeight::Medium)
                    ->description(fn (StockItemLocation $record): string => $record->stockItem->code.' · '.$record->stockItem->category->name),
                TextColumn::make('location.name')
                    ->label('Location')
                    ->description(fn (StockItemLocation $record): ?string => $record->bin === null ? null : "Bin {$record->bin}"),
                TextColumn::make('on_hand')
                    ->label('On hand')
                    ->state(fn (StockItemLocation $record): string => self::qty((string) $record->getAttribute('on_hand'), $record))
                    ->color('danger')
                    ->alignEnd(),
                TextColumn::make('reorder_level')
                    ->label('Reorder at')
                    ->state(fn (StockItemLocation $record): string => self::qty($record->reorder_level, $record))
                    ->alignEnd(),
                TextColumn::make('par_level')
                    ->label('Par level')
                    ->state(fn (StockItemLocation $record): string => self::qty($record->par_level, $record))
                    ->alignEnd(),
                TextColumn::make('to_order')
                    ->label('To order')
                    ->state(fn (StockItemLocation $record): string => self::qty(self::toOrder($record), $record))
                    ->tooltip('The reorder quantity; without one, enough to reach the par level.')
                    ->weight(FontWeight::Bold)
                    ->alignEnd(),
                TextColumn::make('order_value')
                    ->label('About')
                    ->state(fn (StockItemLocation $record): string => self::toOrder($record) === null ? '–'
                        : StockDocumentForm::money((string) BigDecimal::of((string) self::toOrder($record))->multipliedBy($record->stockItem->last_cost)->toScale(2, RoundingMode::HalfUp)))
                    ->tooltip('At the last purchase cost.')
                    ->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('location')
                    ->label('Location')
                    ->options(fn (): array => StockDocumentForm::locations())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->where('stock_item_locations.stock_location_id', $data['value']) : $query),
                SelectFilter::make('category')
                    ->label('Category')
                    ->options(fn (): array => StockCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->where('si.stock_category_id', $data['value']) : $query),
            ]);
    }

    /** The reorder quantity, else what brings it up to par, else nothing. */
    public static function toOrder(StockItemLocation $record): ?string
    {
        if ($record->reorder_qty !== null && BigDecimal::of($record->reorder_qty)->isPositive()) {
            return $record->reorder_qty;
        }
        if ($record->par_level === null) {
            return null;
        }
        $gap = BigDecimal::of($record->par_level)->minus((string) $record->getAttribute('on_hand'));

        return $gap->isPositive() ? (string) $gap : null;
    }

    private static function qty(?string $qty, StockItemLocation $record): string
    {
        return $qty === null ? '–' : StockLedger::trim($qty).' '.$record->stockItem->baseUnit->code;
    }

    protected function csvColumns(): array
    {
        $columns = [
            'Item code' => fn (StockItemLocation $r): string => $r->stockItem->code,
            'Item' => fn (StockItemLocation $r): string => $r->stockItem->name,
            'Location' => fn (StockItemLocation $r): string => $r->location->name,
            'Bin' => fn (StockItemLocation $r): ?string => $r->bin,
            'On hand' => fn (StockItemLocation $r): string => StockLedger::trim((string) $r->getAttribute('on_hand')),
            'Reorder at' => fn (StockItemLocation $r): ?string => $r->reorder_level === null ? null : StockLedger::trim($r->reorder_level),
            'Par level' => fn (StockItemLocation $r): ?string => $r->par_level === null ? null : StockLedger::trim($r->par_level),
            'To order' => fn (StockItemLocation $r): ?string => ($q = self::toOrder($r)) === null ? null : StockLedger::trim($q),
            'Unit' => fn (StockItemLocation $r): string => $r->stockItem->baseUnit->code,
        ];

        return $columns;
    }
}
