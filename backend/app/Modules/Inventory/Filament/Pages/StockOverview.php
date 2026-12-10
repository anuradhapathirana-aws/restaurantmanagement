<?php

namespace App\Modules\Inventory\Filament\Pages;

use App\Models\User;
use App\Modules\Inventory\Filament\Clusters\StockReports\Pages\StockOnHand;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Filament\Widgets\StockOverviewStats;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\StockReports;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Inventory → Overview (inventory-plan §9.1): the stat cards, then the stock value of each
 * location. A storekeeper lands here (it is the first screen of the Inventory group).
 */
class StockOverview extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $title = 'Stock overview';

    protected static ?string $slug = 'inventory';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('inventory.view');
    }

    protected function getHeaderWidgets(): array
    {
        return [StockOverviewStats::class];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $value = DB::table('stock_levels')->join('stock_items as si', 'si.id', '=', 'stock_levels.stock_item_id')
            ->whereColumn('stock_levels.stock_location_id', 'stock_locations.id')
            ->selectRaw('COALESCE(SUM('.StockReports::LEVEL_VALUE.'), 0)');
        $items = DB::table('stock_levels')->whereColumn('stock_levels.stock_location_id', 'stock_locations.id')
            ->where('stock_levels.on_hand', '<>', 0)->selectRaw('COUNT(*)');

        return $table
            ->heading('Stock value by location')
            ->description(fn (): string => 'Total '.StockDocumentForm::money(StockReports::totalValue()).', at average cost')
            ->query(fn (): Builder => StockLocation::query()
                ->select('stock_locations.*')
                ->selectSub($value, 'stock_value')
                ->selectSub($items, 'items_held')
                ->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('stock_levels')
                    ->whereColumn('stock_levels.stock_location_id', 'stock_locations.id')->where('stock_levels.on_hand', '<>', 0))))
            ->defaultSort('code')
            ->paginated(false)
            ->filters([])
            ->recordUrl(fn (StockLocation $record): ?string => StockOnHand::canAccess()
                ? StockOnHand::getUrl(['filters' => ['stock_location_id' => ['value' => $record->getKey()]]])
                : null)
            ->columns([
                TextColumn::make('name')
                    ->label('Location')
                    ->weight(FontWeight::Medium)
                    ->description(fn (StockLocation $record): string => $record->code),
                TextColumn::make('kind')->badge()->color('gray'),
                TextColumn::make('items_held')
                    ->label('Items in stock')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('stock_value')
                    ->label('Stock value')
                    ->state(fn (StockLocation $record): string => StockDocumentForm::money((string) $record->getAttribute('stock_value')))
                    ->weight(FontWeight::Medium)
                    ->alignEnd(),
            ]);
    }
}
