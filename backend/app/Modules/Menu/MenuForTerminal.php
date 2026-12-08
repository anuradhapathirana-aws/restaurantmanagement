<?php

namespace App\Modules\Menu;

use App\Core\Enums\OrderType;
use App\Core\Models\Terminal;
use App\Modules\Menu\Models\MenuCategory;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\MenuItemPrice;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\ModifierGroup;
use App\Modules\Menu\Models\Station;
use App\Modules\Menu\Models\TaxRate;
use Illuminate\Support\Collection;

/**
 * The menu a terminal caches (spec §2, architecture-plan §3.3a): what its outlet sells, in a
 * fixed number of queries. Prices are resolved per order type here, so the POS never works
 * out a price: (outlet + type) → (type) → (outlet) → base price.
 */
final class MenuForTerminal
{
    /** @return array<string, mixed> */
    public function build(Terminal $terminal, int $version): array
    {
        $outletId = (string) $terminal->outlet_id;

        $links = MenuItemOutlet::query()
            ->where('outlet_id', $outletId)
            ->whereHas('menuItem', fn ($q) => $q->where('is_active', true)->whereHas('category', fn ($c) => $c->where('is_active', true)))
            ->with(['menuItem.prices', 'menuItem.modifierGroups' => fn ($q) => $q->where('is_active', true)])
            ->get();

        /** @var Collection<int, MenuItem> $items */
        $items = $links->map(fn (MenuItemOutlet $link): MenuItem => $link->menuItem)->sortBy('code')->values();
        $categoryIds = $items->pluck('menu_category_id')->unique()->all();
        $groupIds = $items->flatMap(fn (MenuItem $item) => $item->modifierGroups->modelKeys())->unique()->all();
        $linkByItem = $links->keyBy('menu_item_id');

        return [
            'version' => $version,
            'categories' => MenuCategory::query()->whereKey($categoryIds)->orderBy('sort')->orderBy('name')->get()
                ->map(fn (MenuCategory $c): array => [
                    'id' => $c->getKey(),
                    'name' => $c->name,
                    'colour_light' => $c->colour_light,
                    'colour_dark' => $c->colour_dark,
                ])->all(),
            'popular' => $links->whereNotNull('popular_sort')->sortBy('popular_sort')->pluck('menu_item_id')->values()->all(),
            // Active stations, plus any switched-off one a dish still points at, so the POS
            // always knows where a line goes (F5 decides how a switched-off station prints).
            'stations' => Station::query()->where('outlet_id', $outletId)
                ->where(fn ($q) => $q->where('is_active', true)->orWhereKey($links->pluck('station_id')->filter()->unique()->values()->all()))
                ->orderBy('sort')->get()
                ->map(fn (Station $s): array => ['id' => $s->getKey(), 'code' => $s->code, 'name' => $s->name])->all(),
            'items' => $items->map(fn (MenuItem $item): array => [
                'id' => $item->getKey(),
                'category_id' => $item->menu_category_id,
                'code' => $item->code,
                'name' => $item->name,
                'kind' => $item->kind->value,
                'barcode' => $item->barcode,
                'prices' => $this->prices($item, $outletId),
                'station_id' => $linkByItem->get($item->getKey())?->station_id,
                'available' => (bool) $linkByItem->get($item->getKey())?->is_available,
                'tax_rate_id' => $item->tax_rate_id,
                'modifier_group_ids' => $item->modifierGroups->modelKeys(),
            ])->all(),
            'modifier_groups' => ModifierGroup::query()->whereKey($groupIds)
                ->with(['modifiers' => fn ($q) => $q->where('is_active', true)])
                ->get()
                ->map(fn (ModifierGroup $g): array => [
                    'id' => $g->getKey(),
                    'name' => $g->name,
                    'selection' => $g->selection->value,
                    'min_select' => $g->min_select,
                    'max_select' => $g->max_select,
                    'options' => $g->modifiers->map(fn (Modifier $m): array => [
                        'id' => $m->getKey(),
                        'name' => $m->name,
                        'price_delta' => $m->price_delta,
                        'is_default' => $m->is_default,
                    ])->values()->all(),
                ])->all(),
            'tax_rates' => TaxRate::query()->get()
                ->map(fn (TaxRate $t): array => ['id' => $t->getKey(), 'name' => $t->name, 'rate' => $t->rate])->all(),
        ];
    }

    /** @return array<string, string> price per order type value, e.g. ['dine_in' => '1650.00', …] */
    private function prices(MenuItem $item, string $outletId): array
    {
        $find = fn (?string $outlet, ?OrderType $type): ?string => $item->prices
            ->first(fn (MenuItemPrice $p): bool => $p->outlet_id === $outlet && $p->order_type === $type)?->price;

        $prices = [];
        foreach (OrderType::cases() as $type) {
            $prices[$type->value] = $find($outletId, $type) ?? $find(null, $type) ?? $find($outletId, null) ?? $item->base_price;
        }

        return $prices;
    }
}
