<?php

namespace App\Modules\Menu;

use App\Core\Enums\OrderType;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\ModifierGroup;

/**
 * What an outlet sells right now, as other modules see it (Send prices every line from here,
 * never from the terminal). The same rules as the terminal's menu (MenuForTerminal): an active
 * dish in an active category, linked to the outlet; only active option groups and options.
 */
final class SellableItems
{
    /**
     * @param  list<string>  $itemIds
     * @return array<string, SellableItem> by dish id; a dish not sold at the outlet is missing
     */
    public function at(string $outletId, OrderType $type, array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $links = MenuItemOutlet::query()
            ->where('outlet_id', $outletId)
            ->whereIn('menu_item_id', array_values(array_unique($itemIds)))
            ->whereHas('menuItem', fn ($q) => $q->where('is_active', true)->whereHas('category', fn ($c) => $c->where('is_active', true)))
            ->with([
                'menuItem.prices',
                'menuItem.taxRate',
                'menuItem.modifierGroups' => fn ($q) => $q->where('is_active', true)->with(['modifiers' => fn ($m) => $m->where('is_active', true)->orderBy('sort')]),
            ])
            ->get();

        $items = [];
        foreach ($links as $link) {
            $item = $link->menuItem;
            $items[$item->getKey()] = new SellableItem(
                id: $item->getKey(),
                code: $item->code,
                name: $item->name,
                ticketName: $item->ticket_name ?: $item->name,
                isBuffetCover: $item->kind === MenuItemKind::BuffetCover,
                stationId: $link->station_id,
                price: $item->priceFor($outletId, $type),
                taxRateId: $item->tax_rate_id,
                taxRate: $item->taxRate->rate,
                groups: $this->groups($item),
            );
        }

        return $items;
    }

    /** @return array<string, array{name: string, min: int, max: int|null, options: array<string, array{name: string, price_delta: string}>}> */
    private function groups(MenuItem $item): array
    {
        $groups = [];
        foreach ($item->modifierGroups as $group) {
            /** @var ModifierGroup $group */
            $groups[$group->getKey()] = [
                'name' => $group->name,
                'min' => $group->min_select,
                'max' => $group->max_select,
                'options' => $group->modifiers->mapWithKeys(fn (Modifier $m): array => [$m->getKey() => ['name' => $m->name, 'price_delta' => $m->price_delta]])->all(),
            ];
        }

        return $groups;
    }
}
