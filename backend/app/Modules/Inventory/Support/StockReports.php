<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Enums\TransferStatus;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The figures behind the Inventory overview and the stock reports (inventory-plan §9.1). Stock is
 * valued at each item's weighted average cost; quantities and money are added up by the database,
 * never in floats.
 */
final class StockReports
{
    /** Waste on the overview: what was thrown away, not what was used up. */
    public const WASTE_TYPES = [StockMovementType::Waste, StockMovementType::Damage];

    /** Stock taken out at cost that isn't a sale (the waste and issues report). */
    public const ISSUE_TYPES = [StockMovementType::Waste, StockMovementType::Damage, StockMovementType::StaffMeal, StockMovementType::DepartmentIssue];

    /** Sent lines older than this aren't counted as "not deducted" any more: a stock count has put them right by then. */
    public const NOT_DEDUCTED_DAYS = 7;

    /** The SQL value of stock_levels at average cost (the query joins stock_items as `si`). */
    public const LEVEL_VALUE = 'ROUND(stock_levels.on_hand * si.avg_cost, 2)';

    public static function totalValue(): string
    {
        $value = DB::table('stock_levels')->join('stock_items as si', 'si.id', '=', 'stock_levels.stock_item_id')
            ->selectRaw('COALESCE(SUM('.self::LEVEL_VALUE.'), 0) AS value')->value('value');

        return (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }

    /** Active items at or below their reorder level at a location they are stocked at (as the Low stock filter). */
    public static function lowStockItems(): int
    {
        return DB::table('stock_items')->whereNull('deleted_at')->where('is_active', true)
            ->whereExists(self::belowReorderLevel(...))->count();
    }

    /** A location where the item (stock_items.id) is at or below its reorder level; no stock row counts as 0. */
    public static function belowReorderLevel(QueryBuilder $query): void
    {
        $query->select(DB::raw(1))
            ->from('stock_item_locations as sil')
            ->leftJoin('stock_levels as sl', fn ($join) => $join->on('sl.stock_item_id', '=', 'sil.stock_item_id')->on('sl.stock_location_id', '=', 'sil.stock_location_id'))
            ->whereColumn('sil.stock_item_id', 'stock_items.id')
            ->where('sil.is_stocked', true)
            ->whereNotNull('sil.reorder_level')
            ->whereRaw('COALESCE(sl.on_hand, 0) <= sil.reorder_level');
    }

    /**
     * Sales whose stock was not taken (F14 D10): sent lines of an item tracking stock, sent after
     * its active recipe was made, not voided, with no cost, in the last NOT_DEDUCTED_DAYS days.
     * The deduction job skips them when neither the station nor the outlet has a stock location.
     *
     * @return Builder<OrderLine>
     */
    public static function notDeducted(?Carbon $since = null): Builder
    {
        $since ??= now()->subDays(self::NOT_DEDUCTED_DAYS);

        return OrderLine::query()
            ->whereNotNull('sent_at')->where('sent_at', '>=', $since)
            ->whereNull('voided_at')->whereNull('cost_total')
            ->whereExists(fn (QueryBuilder $q) => $q->select(DB::raw(1))->from('recipes')
                ->where('recipes.recipeable_type', (new MenuItem)->getMorphClass())
                ->whereColumn('recipes.recipeable_id', 'order_lines.menu_item_id')
                ->where('recipes.is_active', true)
                ->whereColumn('recipes.created_at', '<=', 'order_lines.sent_at'))
            ->whereExists(fn (QueryBuilder $q) => $q->select(DB::raw(1))->from('menu_items')
                ->whereColumn('menu_items.id', 'order_lines.menu_item_id')
                ->where('menu_items.track_stock', true));
    }

    /** The cost of waste and damage since Monday (business dates). */
    public static function wasteThisWeek(): string
    {
        $value = DB::table('stock_movements')
            ->whereIn('type', array_map(fn (StockMovementType $t): string => $t->value, self::WASTE_TYPES))
            ->where('business_date', '>=', now()->startOfWeek()->toDateString())
            ->selectRaw('COALESCE(-SUM(total_cost), 0) AS value')->value('value');

        return (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::HalfUp);
    }

    /** Transfers asked for or on their way. */
    public static function openTransfers(): int
    {
        return StockTransfer::query()->whereIn('status', [TransferStatus::Requested, TransferStatus::Sent])->count();
    }

    /**
     * Ledger rows whose cached level differs from the sum of the item's movements there, and
     * movements with no level row at all. Used by `inventory:check-levels`.
     *
     * @return Collection<int, object{stock_item_id: string, stock_location_id: string, on_hand: string, ledger: string}>
     */
    public static function levelDifferences(): Collection
    {
        $sums = DB::table('stock_movements')
            ->groupBy('stock_item_id', 'stock_location_id')
            ->selectRaw('stock_item_id, stock_location_id, SUM(quantity) AS ledger');

        $levels = DB::table('stock_levels')
            ->leftJoinSub($sums, 'm', fn ($join) => $join->on('m.stock_item_id', '=', 'stock_levels.stock_item_id')->on('m.stock_location_id', '=', 'stock_levels.stock_location_id'))
            ->whereRaw('stock_levels.on_hand <> COALESCE(m.ledger, 0)')
            ->selectRaw('stock_levels.stock_item_id, stock_levels.stock_location_id, stock_levels.on_hand, COALESCE(m.ledger, 0) AS ledger');

        $missing = DB::query()->fromSub($sums, 'm')
            ->whereNotExists(fn (QueryBuilder $q) => $q->select(DB::raw(1))->from('stock_levels')
                ->whereColumn('stock_levels.stock_item_id', 'm.stock_item_id')
                ->whereColumn('stock_levels.stock_location_id', 'm.stock_location_id'))
            ->where('m.ledger', '<>', 0)
            ->selectRaw('m.stock_item_id, m.stock_location_id, 0 AS on_hand, m.ledger');

        /** @var Collection<int, object{stock_item_id: string, stock_location_id: string, on_hand: string, ledger: string}> $rows */
        $rows = $levels->unionAll($missing)->get();

        return $rows;
    }
}
