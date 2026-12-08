<?php

namespace App\Modules\Menu;

use App\Core\Enums\OrderType;
use App\Core\Models\Terminal;
use App\Modules\Menu\Enums\GuestKind;
use App\Modules\Menu\Models\BuffetSession;
use App\Modules\Menu\Models\MenuCategory;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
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
            'buffet_sessions' => $this->buffetSessions($outletId, $linkByItem->keys()->all()),
            'tax_rates' => TaxRate::query()->get()
                ->map(fn (TaxRate $t): array => ['id' => $t->getKey(), 'name' => $t->name, 'rate' => $t->rate])->all(),
        ];
    }

    /**
     * The outlet's active buffet sessions in chip order (spec §4), each with its adult and child
     * cover dish. A session whose cover dish this outlet doesn't sell is left out.
     *
     * @param  list<string>  $soldItemIds
     * @return list<array{id: string, name: string, starts_at: string, ends_at: string, adult_item_id: string, child_item_id: string}>
     */
    private function buffetSessions(string $outletId, array $soldItemIds): array
    {
        return BuffetSession::query()->active()->where('outlet_id', $outletId)->with('rates')
            ->orderBy('sort')->orderBy('starts_at')->get()
            ->map(fn (BuffetSession $s): array => [
                'id' => $s->getKey(),
                'name' => $s->name,
                'starts_at' => substr($s->starts_at, 0, 5),
                'ends_at' => substr($s->ends_at, 0, 5),
                'adult_item_id' => (string) $s->coverItemId(GuestKind::Adult),
                'child_item_id' => (string) $s->coverItemId(GuestKind::Child),
            ])
            ->filter(fn (array $s): bool => in_array($s['adult_item_id'], $soldItemIds, true) && in_array($s['child_item_id'], $soldItemIds, true))
            ->values()->all();
    }

    /** @return array<string, string> price per order type value, e.g. ['dine_in' => '1650.00', …] */
    private function prices(MenuItem $item, string $outletId): array
    {
        $prices = [];
        foreach (OrderType::cases() as $type) {
            $prices[$type->value] = $item->priceFor($outletId, $type);
        }

        return $prices;
    }
}
