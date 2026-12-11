<?php

namespace App\Modules\Inventory\Filament\Resources\Recipes;

use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What a recipe can belong to (inventory-plan §4): a dish (or drink), an option, or a stock item
 * prepared in house. Bought-in items keep the hidden one-line recipe of their Track stock switch,
 * so they never show on the Recipes screen.
 */
final class RecipeOwners
{
    public const DISH = 'menu_item';

    public const OPTION = 'modifier';

    public const PREP = 'stock_item';

    /** @return array<string, string> */
    public static function kinds(): array
    {
        return [self::DISH => 'Dish or drink', self::OPTION => 'Option', self::PREP => 'Prepared in house'];
    }

    public static function kindLabel(string $type): string
    {
        return self::kinds()[$type] ?? $type;
    }

    /** @return array<string, string> owners of that kind still without a recipe, plus $keep */
    public static function options(?string $type, ?string $keep = null): array
    {
        $withRecipe = fn (string $morph): Builder => Recipe::query()->select('recipeable_id')
            ->where('recipeable_type', $morph)->where('is_active', true);

        return match ($type) {
            self::DISH => MenuItem::query()->with('category')
                ->whereIn('kind', [MenuItemKind::Dish, MenuItemKind::Drink, MenuItemKind::Other])
                ->where(fn (Builder $q): Builder => $q->where('is_active', true)->whereNotIn('id', $withRecipe(self::DISH))->orWhereKey($keep))
                ->orderBy('name')->get()
                ->mapWithKeys(fn (MenuItem $i): array => [$i->getKey() => "{$i->name} ({$i->code})"])->all(),
            self::OPTION => Modifier::query()->with('group')
                ->where(fn (Builder $q): Builder => $q->where('is_active', true)->whereNotIn('id', $withRecipe(self::OPTION))->orWhereKey($keep))
                ->get()->sortBy(fn (Modifier $m): string => $m->group->name.' '.$m->name)
                ->mapWithKeys(fn (Modifier $m): array => [$m->getKey() => "{$m->group->name}: {$m->name}"])->all(),
            self::PREP => StockItem::query()->where('kind', StockItemKind::Prep)
                ->where(fn (Builder $q): Builder => $q->where('is_active', true)->whereNotIn('id', $withRecipe(self::PREP))->orWhereKey($keep))
                ->orderBy('name')->get()
                ->mapWithKeys(fn (StockItem $i): array => [$i->getKey() => "{$i->name} ({$i->code})"])->all(),
            default => [],
        };
    }

    public static function find(?string $type, ?string $id): MenuItem|Modifier|StockItem|null
    {
        if ($id === null || $id === '') {
            return null;
        }

        return match ($type) {
            self::DISH => MenuItem::withTrashed()->find($id),
            self::OPTION => Modifier::withTrashed()->with('group')->find($id),
            self::PREP => StockItem::withTrashed()->with('baseUnit')->find($id),
            default => null,
        };
    }

    /** "Chicken Kottu", "Protein: Prawn", "Curry sauce" */
    public static function name(?Model $owner): string
    {
        return match (true) {
            $owner instanceof MenuItem, $owner instanceof StockItem => $owner->name,
            $owner instanceof Modifier => $owner->group->name.': '.$owner->name,
            default => '–',
        };
    }

    /** The grey line under the name: the code, or the option's price change. */
    public static function detail(?Model $owner): string
    {
        return match (true) {
            $owner instanceof MenuItem, $owner instanceof StockItem => $owner->code,
            $owner instanceof Modifier => 'Option',
            default => '',
        };
    }
}
