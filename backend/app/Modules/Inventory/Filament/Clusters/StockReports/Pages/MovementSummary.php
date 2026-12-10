<?php

namespace App\Modules\Inventory\Filament\Clusters\StockReports\Pages;

use App\Modules\Inventory\Enums\StockMovementType as T;
use App\Modules\Inventory\Filament\Resources\StockItems\StockItemResource;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Filament\StockReportPage;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockLedger;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Inventory → Reports → Movement summary (inventory-plan §9.1): for each item and location over a
 * period (business days), what it started with, what came in and went out, by kind, and what it
 * ended with. Opening + the movements = closing, always (they all come from the ledger).
 */
class MovementSummary extends StockReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $navigationLabel = 'Movement summary';

    protected static ?string $title = 'Movement summary';

    protected static ?string $slug = 'movement-summary';

    protected static ?int $navigationSort = 2;

    /**
     * The columns between opening and closing: the movement types each one adds up.
     *
     * @var array<string, array{label: string, types: list<T>}>
     */
    private const GROUPS = [
        'received' => ['label' => 'Received', 'types' => [T::Purchase, T::PurchaseReturn]],
        'transfers' => ['label' => 'Transfers', 'types' => [T::TransferIn, T::TransferOut, T::TransferVariance]],
        'sold' => ['label' => 'Sold', 'types' => [T::Sale, T::SaleReversal]],
        'used' => ['label' => 'Waste and issues', 'types' => [T::Waste, T::Damage, T::StaffMeal, T::DepartmentIssue]],
        'adjusted' => ['label' => 'Counts and corrections', 'types' => [T::Opening, T::Correction, T::CountVariance, T::ProductionIn, T::ProductionOut]],
    ];

    public function table(Table $table): Table
    {
        $columns = [
            TextColumn::make('stockItem.name')
                ->label('Item')
                ->weight(FontWeight::Medium)
                ->description(fn (StockMovement $record): string => $record->stockItem->code),
            TextColumn::make('location.name')->label('Location'),
            $this->quantityColumn('opening', 'Opening'),
        ];
        foreach (self::GROUPS as $key => $group) {
            $columns[] = $this->quantityColumn($key, $group['label'], signed: true);
        }
        $columns[] = $this->quantityColumn('closing', 'Closing')->weight(FontWeight::Bold);

        return $table
            ->query(fn (): Builder => $this->summaryQuery())
            ->description(fn (): string => 'Business days '.$this->period()['from']->format('j M Y').' to '.$this->period()['until']->format('j M Y'))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('item_name')->orderBy('stock_location_id'))
            ->recordUrl(fn (StockMovement $record): string => StockItemResource::getUrl('card', ['record' => $record->stock_item_id]))
            ->columns($columns)
            ->filters([
                Filter::make('period')
                    ->label('Business days')
                    ->schema([
                        DatePicker::make('from')->label('From')->native(false)->default(now()->startOfMonth()),
                        DatePicker::make('until')->label('Until')->native(false)->default(now()),
                    ])
                    ->columns(2)
                    ->columnSpan(2)
                    ->query(fn (Builder $query): Builder => $query) // the summary query reads the period itself
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'From '.Carbon::parse($data['from'])->format('j M Y') : null,
                        filled($data['until'] ?? null) ? 'Until '.Carbon::parse($data['until'])->format('j M Y') : null,
                    ]))),
                StockDocumentForm::locationFilter('stock_location_id', 'Location'),
                SelectFilter::make('category')
                    ->label('Category')
                    ->options(fn (): array => StockCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null) ? $query->where('stock_category_id', $data['value']) : $query),
            ]);
    }

    /**
     * One row per item and location that had stock or moved: movements up to the end of the period,
     * split at its start into opening and the period's movements by group.
     *
     * @return Builder<StockMovement>
     */
    private function summaryQuery(): Builder
    {
        $from = $this->period()['from']->toDateString();
        $until = $this->period()['until']->toDateString();

        $query = StockMovement::query()
            ->join('stock_items as si', 'si.id', '=', 'stock_movements.stock_item_id')
            ->where('stock_movements.business_date', '<=', $until)
            ->groupBy('stock_movements.stock_item_id', 'stock_movements.stock_location_id', 'si.name', 'si.stock_category_id')
            ->selectRaw("CONCAT(stock_movements.stock_item_id, '|', stock_movements.stock_location_id) AS id, stock_movements.stock_item_id, stock_movements.stock_location_id, si.name AS item_name, si.stock_category_id")
            ->selectRaw('SUM(CASE WHEN stock_movements.business_date < ? THEN stock_movements.quantity ELSE 0 END) AS opening', [$from]);

        foreach (self::GROUPS as $key => $group) {
            $types = array_map(fn (T $t): string => $t->value, $group['types']);
            $in = implode(', ', array_fill(0, count($types), '?'));
            $query->selectRaw("SUM(CASE WHEN stock_movements.business_date >= ? AND stock_movements.type IN ({$in}) THEN stock_movements.quantity ELSE 0 END) AS {$key}", [$from, ...$types]);
        }

        $query->selectRaw('SUM(stock_movements.quantity) AS closing')
            ->havingRaw('closing <> 0 OR SUM(CASE WHEN stock_movements.business_date >= ? THEN 1 ELSE 0 END) > 0', [$from]);

        // One row per group, read like a table: the filters, sorting and paging work on it as usual.
        return StockMovement::query()->fromSub($query->toBase(), 'stock_movements')->with(['stockItem.baseUnit', 'location']);
    }

    /** @return array{from: Carbon, until: Carbon} the period's first and last business day (this month so far by default) */
    private function period(): array
    {
        $state = (array) ($this->tableFilters['period'] ?? []);
        $from = filled($state['from'] ?? null) ? Carbon::parse($state['from']) : now()->startOfMonth();
        $until = filled($state['until'] ?? null) ? Carbon::parse($state['until']) : now();

        return ['from' => $from->startOfDay(), 'until' => $until->startOfDay()];
    }

    private function quantityColumn(string $name, string $label, bool $signed = false): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->state(function (StockMovement $record) use ($name, $signed): string {
                $qty = StockLedger::trim((string) $record->getAttribute($name));
                if ($qty === '0') {
                    return $signed ? '–' : '0 '.$record->stockItem->baseUnit->code;
                }

                return ($signed && ! str_starts_with($qty, '-') ? '+' : '').$qty.' '.$record->stockItem->baseUnit->code;
            })
            ->color(fn (StockMovement $record): ?string => $signed ? null : (str_starts_with((string) $record->getAttribute($name), '-') ? 'danger' : null))
            ->alignEnd();
    }

    protected function csvColumns(): array
    {
        $columns = [
            'Item code' => fn (StockMovement $r): string => $r->stockItem->code,
            'Item' => fn (StockMovement $r): string => $r->stockItem->name,
            'Location' => fn (StockMovement $r): string => $r->location->name,
            'Unit' => fn (StockMovement $r): string => $r->stockItem->baseUnit->code,
            'Opening' => fn (StockMovement $r): string => StockLedger::trim((string) $r->getAttribute('opening')),
        ];
        foreach (self::GROUPS as $key => $group) {
            $columns[$group['label']] = fn (StockMovement $r): string => StockLedger::trim((string) $r->getAttribute($key));
        }
        $columns['Closing'] = fn (StockMovement $r): string => StockLedger::trim((string) $r->getAttribute('closing'));

        return $columns;
    }
}
