<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Models\Outlet;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\Station;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Models\OrderLineModifier;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The stock sent lines take (inventory-plan §6), run by DeductStockForOrderLines after Send:
 *
 * 1. Each sent line not yet deducted (cost_total empty) whose menu item tracks stock, or with an
 *    option that has a recipe (F15 D3: "Extra cheese" takes cheese even on a dish without one).
 * 2. Its item's active recipe plus each chosen option's (inventory-plan §4) × the line's
 *    quantity, added up per stock item, in its base unit, plus waste.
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
            $lines = OrderLine::query()->with(['order:id,outlet_id', 'modifiers:id,order_line_id,modifier_id'])
                ->whereKey($lineIds)->whereNotNull('sent_at')->whereNull('cost_total')
                ->get();
            if ($lines->isEmpty()) {
                return;
            }

            $tracked = MenuItem::withTrashed()->whereKey($lines->pluck('menu_item_id')->unique()->all())
                ->where('track_stock', true)->pluck('id')->all();
            $dishRecipes = self::activeRecipes((new MenuItem)->getMorphClass(), $tracked);
            $optionRecipes = self::activeRecipes((new Modifier)->getMorphClass(), $lines->flatMap->modifiers->pluck('modifier_id')->unique()->values()->all());

            // A line takes stock when its dish tracks stock or any chosen option has a recipe (F15 D3).
            $recipesOf = fn (OrderLine $line): array => array_values(array_filter([
                in_array($line->menu_item_id, $tracked, true) ? $dishRecipes->get($line->menu_item_id) : null,
                ...$line->modifiers->map(fn (OrderLineModifier $m): ?Recipe => $optionRecipes->get($m->modifier_id))->all(),
            ]));
            $lines = $lines->filter(fn (OrderLine $line): bool => $recipesOf($line) !== []);
            if ($lines->isEmpty()) {
                return;
            }

            $stationLocations = Station::withTrashed()->whereKey($lines->pluck('station_id')->filter()->unique()->all())->pluck('stock_location_id', 'id');
            $outletLocations = Outlet::query()->whereKey($lines->pluck('order.outlet_id')->unique()->all())->pluck('default_stock_location_id', 'id');

            $entries = [];
            $deducted = [];
            foreach ($lines as $line) {
                $location = $stationLocations->get($line->station_id) ?? $outletLocations->get($line->order->outlet_id);
                if ($location === null) {
                    Log::warning('Stock not taken for a sale: no stock location for its station or outlet.', ['order_line' => $line->getKey(), 'item' => $line->item_name]);

                    continue;
                }
                $uses = [];
                foreach ($recipesOf($line) as $recipe) {
                    foreach ($this->uses($recipe, $line->quantity) as $stockItemId => $quantity) {
                        $uses[$stockItemId] = ($uses[$stockItemId] ?? BigDecimal::zero())->plus($quantity);
                    }
                }
                foreach ($uses as $stockItemId => $quantity) {
                    $entries[] = new StockEntry($stockItemId, (string) $location, StockMovementType::Sale, (string) $quantity->negated(), $line, occurredAt: $line->sent_at);
                }
                $deducted[] = $line;
            }

            $this->ledger->post($entries, null, neverBlock: true);
            $this->setCostTotals($deducted);
        });
    }

    /**
     * The active recipes of these owners, keyed by owner id.
     *
     * @param  list<string>  $ownerIds
     * @return Collection<string, Recipe>
     */
    private static function activeRecipes(string $morph, array $ownerIds): Collection
    {
        if ($ownerIds === []) {
            return new Collection;
        }

        return Recipe::query()->with('lines.unit')
            ->where('recipeable_type', $morph)->whereIn('recipeable_id', $ownerIds)->where('is_active', true)
            ->get()->keyBy('recipeable_id');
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
