<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Models\Outlet;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Station;
use App\Modules\Orders\Models\OrderLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The stock sent lines take (inventory-plan §6), run by DeductStockForOrderLines after Send:
 *
 * 1. Each sent line not yet deducted (cost_total empty) whose menu item tracks stock.
 * 2. Its item's active recipe × the line's quantity, in each stock item's base unit, plus waste.
 * 3. From the station's stock location, else the outlet's default stock location. With neither,
 *    the line is skipped with a warning; the dashboard counts it ("not deducted").
 * 4. One `sale` movement per stock item, at the average cost, dated when the line was sent; the
 *    stock check never blocks a sale. The line's cost_total is what it took.
 *
 * Safe to run again: a line already deducted is skipped, and the ledger never writes the same
 * (line, item, sale) twice. A line voided after Send is still deducted (the void returns it).
 */
final class TakeStockForSales
{
    public function __construct(private readonly StockLedger $ledger) {}

    /** @param list<string> $lineIds */
    public function handle(array $lineIds): void
    {
        if ($lineIds === []) {
            return;
        }

        DB::transaction(function () use ($lineIds): void {
            $lines = OrderLine::query()->with('order:id,outlet_id')
                ->whereKey($lineIds)->whereNotNull('sent_at')->whereNull('cost_total')
                ->get();
            $tracked = MenuItem::withTrashed()->whereKey($lines->pluck('menu_item_id')->unique()->all())
                ->where('track_stock', true)->pluck('id')->all();
            $lines = $lines->filter(fn (OrderLine $line): bool => in_array($line->menu_item_id, $tracked, true));
            if ($lines->isEmpty()) {
                return;
            }

            $recipes = Recipe::query()->with('lines.unit')
                ->where('recipeable_type', (new MenuItem)->getMorphClass())->whereIn('recipeable_id', $tracked)->where('is_active', true)
                ->get()->keyBy('recipeable_id');
            $stationLocations = Station::withTrashed()->whereKey($lines->pluck('station_id')->filter()->unique()->all())->pluck('stock_location_id', 'id');
            $outletLocations = Outlet::query()->whereKey($lines->pluck('order.outlet_id')->unique()->all())->pluck('default_stock_location_id', 'id');

            $entries = [];
            $deducted = [];
            foreach ($lines as $line) {
                $location = $stationLocations->get($line->station_id) ?? $outletLocations->get($line->order->outlet_id);
                $recipe = $recipes->get($line->menu_item_id);
                if ($location === null || $recipe === null) {
                    Log::warning('Stock not taken for a sale: no stock location for its station or outlet.', ['order_line' => $line->getKey(), 'item' => $line->item_name]);

                    continue;
                }
                foreach ($this->uses($recipe, $line->quantity) as $stockItemId => $quantity) {
                    $entries[] = new StockEntry($stockItemId, (string) $location, StockMovementType::Sale, (string) $quantity->negated(), $line, occurredAt: $line->sent_at);
                }
                $deducted[] = $line;
            }

            $this->ledger->post($entries, null, neverBlock: true);
            $this->setCostTotals($deducted);
        });
    }

    /**
     * What one line takes, per stock item, in base units: quantity × unit factor × (1 + waste%) × sold ÷ yield.
     *
     * @return array<string, BigDecimal>
     */
    private function uses(Recipe $recipe, int $sold): array
    {
        $uses = [];
        foreach ($recipe->lines as $line) {
            $quantity = BigDecimal::of($line->quantity)
                ->multipliedBy($line->unit->factor_to_base)
                ->multipliedBy(BigDecimal::of($line->waste_percent)->dividedBy(100, 4)->plus(1))
                ->multipliedBy($sold)
                ->dividedBy($recipe->yield_qty, 3, RoundingMode::HalfUp);
            $uses[$line->stock_item_id] = ($uses[$line->stock_item_id] ?? BigDecimal::zero())->plus($quantity);
        }

        return $uses;
    }

    /**
     * cost_total = the cost of the line's sale movements, read back from the ledger so a retry
     * that wrote nothing new still sets it.
     *
     * @param  list<OrderLine>  $lines
     */
    private function setCostTotals(array $lines): void
    {
        if ($lines === []) {
            return;
        }
        $costs = StockMovement::query()
            ->where('source_type', (new OrderLine)->getMorphClass())
            ->whereIn('source_id', array_map(fn (OrderLine $l): string => (string) $l->getKey(), $lines))
            ->where('type', StockMovementType::Sale)
            ->groupBy('source_id')
            ->selectRaw('source_id, SUM(total_cost) AS cost')
            ->pluck('cost', 'source_id');

        foreach ($lines as $line) {
            $line->forceFill(['cost_total' => (string) BigDecimal::of((string) ($costs->get($line->getKey()) ?? '0'))->negated()->toScale(2, RoundingMode::HalfUp)])->save();
        }
    }
}
