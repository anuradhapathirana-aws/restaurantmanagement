<?php

namespace App\Modules\Inventory\Filament\Clusters\StockReports\Pages;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Filament\StockMovementColumns;
use App\Modules\Inventory\Filament\StockReportPage;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Inventory\Support\StockReports;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Inventory → Reports → Waste and issues (inventory-plan §4, §9.1): stock taken out at cost that
 * wasn't sold: waste, damage, staff meals and department issues ("Housekeeping used 41,200 of
 * amenities in December"). Amounts show as positive; the description adds up the rows shown.
 */
class WasteAndIssues extends StockReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static ?string $navigationLabel = 'Waste and issues';

    protected static ?string $title = 'Waste and issues';

    protected static ?string $slug = 'waste-and-issues';

    protected static ?int $navigationSort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => StockMovementColumns::eagerLoad(StockMovement::query()
                ->whereIn('type', array_map(fn (StockMovementType $t): string => $t->value, StockReports::ISSUE_TYPES))))
            ->description(fn (): string => 'Total '.StockDocumentForm::money($this->totalValue()).', at cost')
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('occurred_at')->orderByDesc('id'))
            ->columns([
                StockMovementColumns::when(),
                TextColumn::make('stockItem.name')
                    ->label('Item')
                    ->description(fn (StockMovement $record): string => $record->stockItem->code),
                StockMovementColumns::type(),
                StockMovementColumns::location(),
                TextColumn::make('department.name')->label('Issued to')->placeholder('–'),
                StockMovementColumns::quantity(outward: true),
                StockMovementColumns::value(outward: true),
                StockMovementColumns::by(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('What')
                    ->options(collect(StockReports::ISSUE_TYPES)->mapWithKeys(fn (StockMovementType $t): array => [$t->value => $t->getLabel()])->all())
                    ->multiple(),
                StockDocumentForm::locationFilter('stock_location_id', 'Location'),
                SelectFilter::make('department_id')->label('Issued to')->relationship('department', 'name'),
                StockDocumentForm::userFilter('stock_movements', 'created_by', 'By'),
                StockDocumentForm::dateFilter('business_date', 'Business day'),
            ]);
    }

    private function totalValue(): string
    {
        $query = $this->getFilteredTableQuery();

        return $query === null ? '0' : (string) $query->toBase()->reorder()->selectRaw('COALESCE(-SUM(total_cost), 0) AS total')->value('total');
    }

    protected function csvColumns(): array
    {
        $columns = [
            'Business day' => fn (StockMovement $r): string => $r->business_date->toDateString(),
            'When' => fn (StockMovement $r): string => $r->occurred_at->format('Y-m-d H:i'),
            'Item code' => fn (StockMovement $r): string => $r->stockItem->code,
            'Item' => fn (StockMovement $r): string => $r->stockItem->name,
            'What' => fn (StockMovement $r): string => $r->type->getLabel(),
            'Document' => fn (StockMovement $r): ?string => StockMovementColumns::documentNumber($r),
            'Location' => fn (StockMovement $r): string => $r->location->name,
            'Issued to' => fn (StockMovement $r): ?string => $r->department?->name,
            'Quantity' => fn (StockMovement $r): string => StockLedger::trim(ltrim($r->quantity, '-')),
            'Unit' => fn (StockMovement $r): string => $r->stockItem->baseUnit->code,
            'Value' => fn (StockMovement $r): string => ltrim($r->total_cost, '-'),
            'By' => fn (StockMovement $r): ?string => $r->createdBy?->name,
        ];

        return $columns;
    }
}
