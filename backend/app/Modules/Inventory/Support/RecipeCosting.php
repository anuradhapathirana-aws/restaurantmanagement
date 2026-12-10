<?php

namespace App\Modules\Inventory\Support;

use App\Core\Settings\SettingsRepository;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Menu\Models\MenuItem;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What a recipe costs today (inventory-plan §4, §7), for the recipe screen and the costing report.
 *
 * - A line costs quantity × unit factor × (1 + waste %) × the stock item's average cost per base
 *   unit. A prep item nobody has produced yet (average cost 0) is costed from its own recipe.
 * - A dish's food cost % is its cost ÷ its price before tax (prices that include tax are taken
 *   back to the net price with the dish's tax rate), in red above `target_food_cost_percent`.
 */
final class RecipeCosting
{
    /** @var array<string, BigDecimal> */
    private array $prepCosts = [];

    public function __construct(private readonly SettingsRepository $settings) {}

    /**
     * The cost of one line, to 4 decimals.
     *
     * @param  string|int|float|null  $quantity
     * @param  string|int|float|null  $wastePercent
     */
    public function lineCost(StockItem $item, ?Unit $unit, mixed $quantity, mixed $wastePercent): BigDecimal
    {
        if ($unit === null || ! is_numeric($quantity)) {
            return BigDecimal::zero()->toScale(4);
        }
        $waste = is_numeric($wastePercent) ? BigDecimal::of((string) $wastePercent) : BigDecimal::zero();

        return BigDecimal::of((string) $quantity)
            ->multipliedBy($unit->factor_to_base)
            ->multipliedBy($waste->dividedBy(100, 4)->plus(1))
            ->multipliedBy($this->unitCost($item))
            ->toScale(4, RoundingMode::HalfUp);
    }

    /** What one portion (a dish, an option) or one base unit of a prep item costs, to 4 decimals. */
    public function perPortion(Recipe $recipe): BigDecimal
    {
        $recipe->loadMissing('lines.stockItem', 'lines.unit');
        $total = BigDecimal::zero();
        foreach ($recipe->lines as $line) {
            $total = $total->plus($this->lineCost($line->stockItem, $line->unit, $line->quantity, $line->waste_percent));
        }

        return $total->dividedBy($this->yieldInBase($recipe), 4, RoundingMode::HalfUp);
    }

    /** The average cost per base unit; a prep item never produced is costed from its recipe. */
    public function unitCost(StockItem $item): BigDecimal
    {
        $avg = BigDecimal::of($item->avg_cost);
        if ($avg->isPositive() || $item->kind !== StockItemKind::Prep) {
            return $avg;
        }
        if (isset($this->prepCosts[$item->getKey()])) {
            return $this->prepCosts[$item->getKey()];
        }
        $this->prepCosts[$item->getKey()] = BigDecimal::zero(); // guards a loop while it is worked out
        $recipe = Recipe::query()->where('recipeable_type', $item->getMorphClass())->where('recipeable_id', $item->getKey())
            ->where('is_active', true)->latest('version')->first();

        return $this->prepCosts[$item->getKey()] = $recipe === null ? BigDecimal::zero() : $this->perPortion($recipe);
    }

    /** A dish's price before tax, to 2 decimals. */
    public function netPrice(MenuItem $item): BigDecimal
    {
        $price = BigDecimal::of($item->base_price);
        if (! $this->settings->for()->bool('tax.prices_include_tax')) {
            return $price;
        }
        $rate = BigDecimal::of($item->loadMissing('taxRate')->taxRate->rate ?? '0');

        return $price->multipliedBy(100)->dividedBy($rate->plus(100), 2, RoundingMode::HalfUp);
    }

    /** Cost ÷ net price as a percent to 1 decimal; null without a price. */
    public function foodCostPercent(BigDecimal $cost, BigDecimal $netPrice): ?BigDecimal
    {
        return $netPrice->isPositive() ? $cost->multipliedBy(100)->dividedBy($netPrice, 1, RoundingMode::HalfUp) : null;
    }

    public function target(): BigDecimal
    {
        return BigDecimal::of((string) $this->settings->for()->get('inventory.target_food_cost_percent'));
    }

    public function aboveTarget(?BigDecimal $percent): bool
    {
        return $percent !== null && $percent->isGreaterThan($this->target());
    }

    /** A dish or an option is one portion; a prep batch makes its yield, in the prep item's base unit. */
    private function yieldInBase(Recipe $recipe): BigDecimal
    {
        $yield = BigDecimal::of($recipe->yield_qty);
        if ($recipe->yield_unit_id !== null) {
            $yield = $yield->multipliedBy(Unit::query()->findOrFail($recipe->yield_unit_id)->factor_to_base);
        }

        return $yield->isPositive() ? $yield : BigDecimal::one();
    }
}
