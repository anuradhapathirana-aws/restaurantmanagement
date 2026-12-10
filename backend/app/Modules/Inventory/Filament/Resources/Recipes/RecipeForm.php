<?php

namespace App\Modules\Inventory\Filament\Resources\Recipes;

use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\RecipeCosting;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Filament\SaveThroughAction;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Recipes screen's pickers and the costs it shows while a recipe is typed (RecipeCosting does
 * the sums; SaveRecipe checks what is saved). Costs are at today's average cost.
 */
final class RecipeForm
{
    /** @return array<string, string> active stock items, plus the one a line already names */
    public static function stockItems(?string $keep): array
    {
        return StockItem::query()->where(fn (Builder $q): Builder => $q->where('is_active', true)->orWhereKey($keep))
            ->orderBy('name')->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (StockItem $item): array => [$item->getKey() => "{$item->name} ({$item->code})"])->all();
    }

    /** @return array<string, string> the units that measure what the item is kept in (g, kg for an item in g) */
    public static function unitsFor(?StockItem $item): array
    {
        if ($item === null) {
            return [];
        }

        return Unit::query()->where('dimension', $item->baseUnit->dimension)->orderBy('factor_to_base')->pluck('code', 'id')->all();
    }

    /** One line's cost while it is typed. */
    public static function lineCost(mixed $stockItemId, mixed $unitId, mixed $quantity, mixed $waste): string
    {
        $item = blank($stockItemId) ? null : StockItem::query()->find($stockItemId);
        if ($item === null || ! is_numeric($quantity)) {
            return '–';
        }

        return StockDocumentForm::money(self::costing()->lineCost($item, blank($unitId) ? null : Unit::query()->find($unitId), $quantity, $waste)->toScale(2, RoundingMode::HalfUp));
    }

    /**
     * The footer: cost · price · food cost % · margin for a dish; cost and price change for an
     * option; batch cost and cost per base unit for a prep item.
     *
     * @param  array<mixed>  $lines
     */
    public static function summary(?string $ownerType, ?string $ownerId, array $lines, mixed $yieldQty, mixed $yieldUnitId): string
    {
        $owner = RecipeOwners::find($ownerType, $ownerId);
        $cost = self::total($lines);
        $money = fn (BigDecimal $amount): string => StockDocumentForm::money($amount->toScale(2, RoundingMode::HalfUp));

        if ($owner instanceof StockItem) {
            $unit = blank($yieldUnitId) ? null : Unit::query()->find($yieldUnitId);
            if ($unit === null || ! is_numeric($yieldQty) || ! BigDecimal::of((string) $yieldQty)->isPositive()) {
                return "Cost per batch {$money($cost)}";
            }
            $base = BigDecimal::of((string) $yieldQty)->multipliedBy($unit->factor_to_base);
            $perBase = $cost->dividedBy($base, 4, RoundingMode::HalfUp);

            return "Cost per batch {$money($cost)}  ·  Makes ".StockLedger::trim($base).' '.$owner->baseUnit->code
                .'  ·  Cost per '.$owner->baseUnit->code.' '.SaveThroughAction::currency().' '.number_format((float) (string) $perBase, 4);
        }
        if ($owner instanceof Modifier) {
            return "Cost per portion {$money($cost)}  ·  Price change {$money(BigDecimal::of($owner->price_delta))}";
        }
        if (! $owner instanceof MenuItem) {
            return "Cost per portion {$money($cost)}";
        }

        $price = self::costing()->netPrice($owner);
        $percent = self::costing()->foodCostPercent($cost, $price);

        return "Cost per portion {$money($cost)}  ·  Price before tax {$money($price)}"
            .'  ·  Food cost '.($percent === null ? '–' : $percent.'%')
            ."  ·  Margin {$money($price->minus($cost))}"
            .(self::costing()->aboveTarget($percent) ? '  ·  Above the '.self::costing()->target()->toScale(0, RoundingMode::HalfUp).'% target' : '');
    }

    /** @param  array<mixed>  $lines */
    public static function isAboveTarget(?string $ownerType, ?string $ownerId, array $lines): bool
    {
        $owner = RecipeOwners::find($ownerType, $ownerId);
        if (! $owner instanceof MenuItem) {
            return false;
        }

        return self::costing()->aboveTarget(self::costing()->foodCostPercent(self::total($lines), self::costing()->netPrice($owner)));
    }

    public static function recordCost(Recipe $recipe): string
    {
        return StockDocumentForm::money(self::record($recipe)['cost']->toScale(2, RoundingMode::HalfUp));
    }

    /** "per portion", or "per kg" for a prep item. */
    public static function recordCostBasis(Recipe $recipe): string
    {
        $owner = $recipe->recipeable;

        return $owner instanceof StockItem ? 'per '.$owner->baseUnit->code : 'per portion';
    }

    public static function recordPrice(Recipe $recipe): string
    {
        $owner = $recipe->recipeable;

        return match (true) {
            $owner instanceof MenuItem => StockDocumentForm::money(self::costing()->netPrice($owner)),
            $owner instanceof Modifier => (BigDecimal::of($owner->price_delta)->isPositive() ? '+' : '').StockDocumentForm::money($owner->price_delta),
            default => '–',
        };
    }

    public static function recordFoodCost(Recipe $recipe): ?string
    {
        $percent = self::record($recipe)['percent'];

        return $percent === null ? null : $percent.'%';
    }

    public static function recordAboveTarget(Recipe $recipe): bool
    {
        return self::costing()->aboveTarget(self::record($recipe)['percent']);
    }

    /**
     * Worked out once per row per request (the list asks for it in several columns).
     *
     * @return array{cost: BigDecimal, percent: ?BigDecimal}
     */
    private static function record(Recipe $recipe): array
    {
        return once(function () use ($recipe): array {
            $cost = self::costing()->perPortion($recipe);
            $owner = $recipe->recipeable;

            return ['cost' => $cost, 'percent' => $owner instanceof MenuItem ? self::costing()->foodCostPercent($cost, self::costing()->netPrice($owner)) : null];
        });
    }

    /** @param  array<mixed>  $lines */
    private static function total(array $lines): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($lines as $line) {
            if (! is_array($line) || blank($line['stock_item_id'] ?? null) || ! is_numeric($line['quantity'] ?? null)) {
                continue;
            }
            $item = StockItem::query()->find($line['stock_item_id']);
            if ($item === null) {
                continue;
            }
            $unit = blank($line['unit_id'] ?? null) ? null : Unit::query()->find($line['unit_id']);
            $total = $total->plus(self::costing()->lineCost($item, $unit, $line['quantity'], $line['waste_percent'] ?? null));
        }

        return $total;
    }

    private static function costing(): RecipeCosting
    {
        return app(RecipeCosting::class);
    }
}
