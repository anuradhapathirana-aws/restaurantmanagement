<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\DocumentLine;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Recipes (inventory-plan §4): what one sale of a dish or an option uses, or
 * what one batch of a prep item takes.
 *
 * - A dish's base recipe leaves out what a required option replaces (the protein); each option
 *   carries its own ingredients.
 * - Saving makes the next version and switches the old one off (kept for audit). Saving the same
 *   recipe again changes nothing.
 * - A dish takes stock exactly while it has an active recipe (F15 D1): saving switches its
 *   `track_stock` on; StopRecipe switches both off. Bought-in items keep their own Track stock
 *   toggle (LinkRetailStock) and buffet covers never take stock.
 * - Each line's unit must measure what its stock item is kept in (weight, volume or pieces); a
 *   prep item can't use itself, directly or through another prep item.
 */
final class SaveRecipe
{
    public const NO_RECIPE_FOR_KIND = 'A bought-in item takes stock through its Track stock switch, and a buffet cover never takes stock.';

    public const NOT_PREP = 'Only a stock item prepared in house has a recipe.';

    /**
     * @param  array{
     *     yield_qty?: string|int|float|null, yield_unit_id?: string|null, note?: string|null,
     *     lines: list<array{stock_item_id: string|null, quantity: string|int|float|null, unit_id: string|null, waste_percent?: string|int|float|null}>,
     * }  $data  yield only for a prep item (a dish or an option is one portion)
     *
     * @throws ValidationException
     */
    public function handle(MenuItem|Modifier|StockItem $owner, array $data, User $by): Recipe
    {
        self::checkOwner($owner);
        if ($owner instanceof StockItem) {
            $owner->loadMissing('baseUnit');
        }
        $isPrep = $owner instanceof StockItem;
        [$yieldQty, $yieldUnitId] = $isPrep ? $this->yield($owner, $data) : ['1.000', null];
        $lines = $this->lines($owner, $data['lines']);
        $note = trim((string) ($data['note'] ?? '')) ?: null;

        return DB::transaction(function () use ($owner, $yieldQty, $yieldUnitId, $lines, $note, $by): Recipe {
            $owner::query()->whereKey($owner->getKey())->lockForUpdate()->first();
            $current = self::activeRecipe($owner);

            if ($current !== null && self::same($current, $yieldQty, $yieldUnitId, $note, $lines)) {
                return $current;
            }

            $current?->forceFill(['is_active' => false, 'updated_by' => $by->getKey()])->save();
            $recipe = Recipe::query()->create([
                'recipeable_type' => $owner->getMorphClass(),
                'recipeable_id' => $owner->getKey(),
                'version' => self::lastVersion($owner) + 1,
                'yield_qty' => $yieldQty,
                'yield_unit_id' => $yieldUnitId,
                'note' => $note,
                'updated_by' => $by->getKey(),
            ]);
            foreach ($lines as $sort => $line) {
                $recipe->lines()->create($line + ['sort' => $sort]);
            }
            if ($owner instanceof MenuItem && ! $owner->track_stock) {
                $owner->forceFill(['track_stock' => true])->save();
            }

            activity('inventory')->performedOn($recipe)->causedBy($by)->event($current === null ? 'created' : 'updated')
                ->withProperties(['owner' => self::ownerName($owner), 'version' => $recipe->version, 'was' => $current?->version, 'lines' => $lines])
                ->log('Recipe of '.self::ownerName($owner)." saved as version {$recipe->version}");

            return $recipe->load('lines');
        });
    }

    /** @throws ValidationException */
    public static function checkOwner(Model $owner): void
    {
        if ($owner instanceof MenuItem && in_array($owner->kind, [MenuItemKind::Retail, MenuItemKind::BuffetCover], true)) {
            throw ValidationException::withMessages(['lines' => self::NO_RECIPE_FOR_KIND]);
        }
        if ($owner instanceof StockItem && $owner->kind !== StockItemKind::Prep) {
            throw ValidationException::withMessages(['lines' => self::NOT_PREP]);
        }
    }

    public static function activeRecipe(Model $owner): ?Recipe
    {
        return Recipe::query()->with('lines')
            ->where('recipeable_type', $owner->getMorphClass())->where('recipeable_id', $owner->getKey())
            ->where('is_active', true)->latest('version')->first();
    }

    public static function ownerName(Model $owner): string
    {
        return match (true) {
            $owner instanceof MenuItem => "{$owner->code} {$owner->name}",
            $owner instanceof StockItem => "{$owner->code} {$owner->name}",
            $owner instanceof Modifier => $owner->loadMissing('group')->group->name.': '.$owner->name,
            default => (string) $owner->getKey(),
        };
    }

    private static function lastVersion(Model $owner): int
    {
        return (int) Recipe::query()->where('recipeable_type', $owner->getMorphClass())->where('recipeable_id', $owner->getKey())->max('version');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string}
     *
     * @throws ValidationException
     */
    private function yield(StockItem $owner, array $data): array
    {
        try {
            $qty = BigDecimal::of(trim((string) ($data['yield_qty'] ?? '')) ?: '0')->toScale(3, RoundingMode::HalfUp);
        } catch (MathException) {
            throw ValidationException::withMessages(['yield_qty' => 'Enter how much one batch makes as a number.']);
        }
        if (! $qty->isPositive()) {
            throw ValidationException::withMessages(['yield_qty' => 'Enter how much one batch makes.']);
        }
        $unit = self::unitFor($owner, $data['yield_unit_id'] ?? null);
        if ($unit === null) {
            throw ValidationException::withMessages(['yield_unit_id' => "Choose a unit {$owner->name} is measured in."]);
        }

        return [(string) $qty, $unit->getKey()];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{stock_item_id: string, quantity: string, unit_id: string, waste_percent: string}>
     *
     * @throws ValidationException
     */
    private function lines(Model $owner, array $rows): array
    {
        DocumentLine::requireSome($rows);
        $lines = [];
        foreach ($rows as $i => $row) {
            $item = DocumentLine::item(trim((string) ($row['stock_item_id'] ?? '')) ?: null, $i + 1);
            if ($owner instanceof StockItem && self::uses($item, $owner)) {
                throw DocumentLine::refuse($i + 1, $item->is($owner) ? "{$owner->name} can't go into its own recipe." : "{$item->name} is made from {$owner->name}, so it can't go into it.");
            }
            $unit = self::unitFor($item, $row['unit_id'] ?? null);
            if ($unit === null) {
                throw DocumentLine::refuse($i + 1, "choose a unit {$item->name} is measured in.");
            }
            $quantity = DocumentLine::quantity($row['quantity'] ?? null, $i + 1);
            try {
                $waste = BigDecimal::of(trim((string) ($row['waste_percent'] ?? '')) ?: '0')->toScale(2, RoundingMode::HalfUp);
            } catch (MathException) {
                throw DocumentLine::refuse($i + 1, 'enter the waste as a number.');
            }
            if ($waste->isNegative() || $waste->isGreaterThanOrEqualTo(100)) {
                throw DocumentLine::refuse($i + 1, 'the waste must be from 0 to 99.99%.');
            }

            $lines[] = [
                'stock_item_id' => $item->getKey(),
                'quantity' => (string) $quantity,
                'unit_id' => $unit->getKey(),
                'waste_percent' => (string) $waste,
            ];
        }

        return $lines;
    }

    /** A unit of the same dimension as the item's base unit (g / kg for an item kept in g). */
    private static function unitFor(StockItem $item, mixed $unitId): ?Unit
    {
        $unitId = trim((string) $unitId);
        $unit = $unitId === '' ? null : Unit::query()->find($unitId);

        return $unit !== null && $unit->dimension === $item->baseUnit->dimension ? $unit : null;
    }

    /** Whether $item is $prep or is made (through any prep recipes) from $prep. */
    private static function uses(StockItem $item, StockItem $prep): bool
    {
        $seen = [];
        $queue = [$item->getKey()];
        while ($queue !== []) {
            $id = array_shift($queue);
            if ($id === $prep->getKey()) {
                return true;
            }
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $queue = [...$queue, ...Recipe::query()
                ->join('recipe_lines', 'recipe_lines.recipe_id', '=', 'recipes.id')
                ->where('recipes.recipeable_type', $prep->getMorphClass())->where('recipes.recipeable_id', $id)
                ->where('recipes.is_active', true)
                ->pluck('recipe_lines.stock_item_id')->all()];
        }

        return false;
    }

    /** @param  list<array{stock_item_id: string, quantity: string, unit_id: string, waste_percent: string}>  $lines */
    private static function same(Recipe $current, string $yieldQty, ?string $yieldUnitId, ?string $note, array $lines): bool
    {
        $now = $current->lines->map(fn ($l): array => [
            'stock_item_id' => $l->stock_item_id,
            'quantity' => (string) BigDecimal::of($l->quantity)->toScale(3),
            'unit_id' => $l->unit_id,
            'waste_percent' => (string) BigDecimal::of($l->waste_percent)->toScale(2),
        ])->values()->all();

        return BigDecimal::of($current->yield_qty)->isEqualTo($yieldQty)
            && $current->yield_unit_id === $yieldUnitId
            && $current->note === $note
            && $now === $lines;
    }
}
