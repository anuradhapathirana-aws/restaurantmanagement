<?php

namespace App\Modules\Menu\Filament\Resources\Dishes\Pages;

use App\Core\Enums\OrderType;
use App\Core\Models\Outlet;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\MenuItemPrice;

/** Turns a dish into the form's rows and back, for CreateDish and EditDish. */
final class DishForm
{
    /**
     * One row per active outlet: sold here, station, place in Popular.
     *
     * @return list<array{outlet_id: string, outlet_name: string, sold: bool, station_id: ?string, popular_sort: ?int}>
     */
    public static function outletRows(?MenuItem $item): array
    {
        $links = $item?->outlets()->get()->keyBy('outlet_id');

        return Outlet::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            ->map(function (Outlet $outlet) use ($links, $item): array {
                /** @var MenuItemOutlet|null $link */
                $link = $links?->get($outlet->getKey());

                return [
                    'outlet_id' => (string) $outlet->getKey(),
                    'outlet_name' => $outlet->name,
                    'sold' => $item === null || $link !== null,
                    'station_id' => $link?->station_id,
                    'popular_sort' => $link?->popular_sort,
                ];
            })->values()->all();
    }

    /** @return list<array{outlet_id: ?string, order_type: ?OrderType, price: string}> */
    public static function priceRows(MenuItem $item): array
    {
        return $item->prices()->get()->map(fn (MenuItemPrice $p): array => [
            'outlet_id' => $p->outlet_id,
            'order_type' => $p->order_type,
            'price' => $p->price,
        ])->values()->all();
    }

    /**
     * The form's data as SaveMenuItem takes it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toAction(array $data): array
    {
        $data['outlets'] = array_values(array_map(fn (array $row): array => [
            'outlet_id' => (string) $row['outlet_id'],
            'sold' => (bool) ($row['sold'] ?? false),
            'station_id' => $row['station_id'] ?? null,
            'popular_sort' => $row['popular_sort'] ?? null,
        ], (array) ($data['outlets'] ?? [])));
        $data['prices'] = array_values((array) ($data['prices'] ?? []));
        $data['modifier_group_ids'] = array_values((array) ($data['modifier_group_ids'] ?? []));

        return $data;
    }
}
