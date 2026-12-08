<?php

namespace App\Modules\Menu\Actions;

use App\Core\Enums\OrderType;
use App\Models\User;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuCategory;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\MenuItemOutlet;
use App\Modules\Menu\Models\MenuItemPrice;
use App\Modules\Menu\Models\ModifierGroup;
use App\Modules\Menu\Models\Station;
use App\Modules\Menu\Models\TaxRate;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Menu → Dishes: a dish with its outlets, option groups and prices, saved together.
 * - The code has 3 digits, is unique, and starts with its category's digit when the category
 *   has one (decision D6). The barcode is optional and unique.
 * - Outlets: whether it is sold there, the station that makes it (one of that outlet's), and
 *   its place in Popular.
 * - Prices per order type override the base price; the most specific match wins.
 * - Price changes (base price and overrides) are logged with old and new.
 *
 * @phpstan-type OutletRow array{outlet_id: string, sold?: bool, station_id?: ?string, popular_sort?: int|string|null}
 * @phpstan-type PriceRow array{outlet_id?: ?string, order_type?: string|OrderType|null, price: string|int|float|null}
 */
final class SaveMenuItem
{
    public function __construct(private readonly PublishMenuChange $publish) {}

    /**
     * @param  array{menu_category_id: string, code: string, name: string, ticket_name?: ?string, description?: ?string, kind: string|MenuItemKind, barcode?: ?string, base_price: string|int|float, cost_price?: string|int|float|null, tax_rate_id: string, is_active?: bool, modifier_group_ids?: list<string>, outlets?: list<OutletRow>, prices?: list<PriceRow>}  $data
     *
     * @throws ValidationException
     */
    public function handle(?MenuItem $item, array $data, User $by): MenuItem
    {
        $item ??= new MenuItem;
        $code = trim($data['code']);
        $barcode = isset($data['barcode']) && trim((string) $data['barcode']) !== '' ? trim((string) $data['barcode']) : null;

        $this->checkCode($item, $code, (string) $data['menu_category_id']);
        $this->checkBarcode($item, $barcode);
        if (! TaxRate::query()->whereKey($data['tax_rate_id'])->where('is_active', true)->exists() && $item->tax_rate_id !== $data['tax_rate_id']) {
            throw ValidationException::withMessages(['tax_rate_id' => 'Choose an active tax rate.']);
        }
        $basePrice = $this->money($data['base_price'], 'base_price', 'Enter the price.');
        $costPrice = isset($data['cost_price']) && $data['cost_price'] !== '' ? $this->money($data['cost_price'], 'cost_price', 'Enter the cost, or leave it empty.') : null;
        [$outlets, $notSold] = $this->outletRows($data['outlets'] ?? []);
        $prices = $this->priceRows($data['prices'] ?? []);
        $groupIds = $this->groupIds($item, $data['modifier_group_ids'] ?? []);

        try {
            return $this->save($item, $data, $code, $barcode, $basePrice, $costPrice, $outlets, $notSold, $prices, $groupIds, $by);
        } catch (UniqueConstraintViolationException) {
            // Two saves at the same moment took the same code or barcode: say which, as above.
            $this->checkCode($item->exists ? $item : new MenuItem, $code, (string) $data['menu_category_id']);
            $this->checkBarcode($item->exists ? $item : new MenuItem, $barcode);
            throw ValidationException::withMessages(['code' => 'Someone saved this dish at the same moment. Try again.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array{station_id: ?string, popular_sort: ?int}>  $outlets
     * @param  list<string>  $notSold
     * @param  array<string, array{outlet_id: ?string, order_type: ?string, price: string}>  $prices
     * @param  list<string>  $groupIds
     */
    private function save(MenuItem $item, array $data, string $code, ?string $barcode, string $basePrice, ?string $costPrice, array $outlets, array $notSold, array $prices, array $groupIds, User $by): MenuItem
    {
        return DB::transaction(function () use ($item, $data, $code, $barcode, $basePrice, $costPrice, $outlets, $notSold, $prices, $groupIds, $by): MenuItem {
            if ($item->exists) {
                // One save of a dish at a time: its price rows' (outlet, type) pairs can be NULL,
                // which the unique index does not cover.
                MenuItem::query()->whereKey($item->getKey())->lockForUpdate()->first();
            }
            $oldPrice = $item->exists ? $item->base_price : null;
            $item->fill([
                ...Arr::only($data, ['menu_category_id', 'name', 'ticket_name', 'description', 'tax_rate_id', 'is_active']),
                'code' => $code,
                'barcode' => $barcode,
                'kind' => $data['kind'] instanceof MenuItemKind ? $data['kind'] : MenuItemKind::from($data['kind']),
                'base_price' => $basePrice,
                'cost_price' => $costPrice,
            ]);
            $item->forceFill(['updated_by' => $by->getKey(), 'origin' => 'edge']);
            $isNew = ! $item->exists;
            $changes = Arr::except($item->getDirty(), ['updated_by', 'origin']);
            $item->save();

            $item->modifierGroups()->sync(collect($groupIds)->mapWithKeys(fn (string $id, int $i): array => [$id => ['sort' => $i]])->all());
            $this->saveOutlets($item, $outlets, $notSold);
            $priceChanges = $this->savePrices($item, $prices, $by);
            if ($oldPrice !== null && $oldPrice !== $item->base_price) {
                array_unshift($priceChanges, ['price' => 'Base price', 'old' => $oldPrice, 'new' => $item->base_price]);
            }

            activity('menu')->performedOn($item)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['changes' => $changes, 'price_changes' => $priceChanges])
                ->log("{$item->code} {$item->name} ".($isNew ? 'added' : 'changed'));

            $this->publish->handle();

            return $item;
        });
    }

    /** @throws ValidationException */
    private function checkCode(MenuItem $item, string $code, string $categoryId): void
    {
        if (! preg_match('/^\d{3}$/', $code)) {
            throw ValidationException::withMessages(['code' => 'The code has 3 digits, e.g. 101.']);
        }
        $digit = MenuCategory::query()->whereKey($categoryId)->value('code_digit');
        if (is_string($digit) && $digit !== '' && $code[0] !== $digit) {
            throw ValidationException::withMessages(['code' => "Dishes in this category have codes {$digit}xx."]);
        }
        $taken = MenuItem::withTrashed()->where('code', $code)
            ->when($item->exists, fn ($q) => $q->whereKeyNot($item->getKey()))
            ->first();
        if ($taken !== null) {
            throw ValidationException::withMessages(['code' => "{$code} is already {$taken->name}."]);
        }
    }

    /** @throws ValidationException */
    private function checkBarcode(MenuItem $item, ?string $barcode): void
    {
        if ($barcode === null) {
            return;
        }
        if (! preg_match('/^\d{8,14}$/', $barcode)) {
            throw ValidationException::withMessages(['barcode' => 'A barcode has 8 to 14 digits.']);
        }
        $taken = MenuItem::withTrashed()->where('barcode', $barcode)
            ->when($item->exists, fn ($q) => $q->whereKeyNot($item->getKey()))
            ->first();
        if ($taken !== null) {
            throw ValidationException::withMessages(['barcode' => "That barcode is already on {$taken->code} {$taken->name}."]);
        }
    }

    /** @throws ValidationException */
    private function money(string|int|float|null $value, string $field, string $message): string
    {
        try {
            $amount = BigDecimal::of((string) $value);
        } catch (MathException) {
            throw ValidationException::withMessages([$field => $message]);
        }
        if ($amount->isNegative() || $amount->getScale() > 2 || $amount->isGreaterThan('9999999999.99')) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return (string) $amount->toScale(2);
    }

    /**
     * Option groups must exist and be active; a group the dish already has may stay while it is off.
     *
     * @param  array<int, string>  $ids
     * @return list<string>
     *
     * @throws ValidationException
     */
    private function groupIds(MenuItem $item, array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));
        $kept = $item->exists ? $item->modifierGroups()->pluck('modifier_groups.id')->map(fn ($id): string => (string) $id)->all() : [];
        $ok = ModifierGroup::query()->whereKey($ids)->where(fn ($q) => $q->where('is_active', true)->orWhereKey($kept))->pluck('id')->map(fn ($id): string => (string) $id)->all();
        if (array_diff($ids, $ok) !== []) {
            throw ValidationException::withMessages(['modifier_group_ids' => 'Choose active option groups.']);
        }

        return $ids;
    }

    /**
     * @param  list<OutletRow>  $rows
     * @return array{0: array<string, array{station_id: ?string, popular_sort: ?int}>, 1: list<string>} sold rows by outlet id, and the outlets ticked off
     *
     * @throws ValidationException
     */
    private function outletRows(array $rows): array
    {
        $sold = [];
        $notSold = [];
        foreach ($rows as $i => $row) {
            if (! ($row['sold'] ?? true)) {
                $notSold[] = (string) $row['outlet_id'];

                continue;
            }
            $stationId = isset($row['station_id']) && $row['station_id'] !== '' ? $row['station_id'] : null;
            if ($stationId !== null && ! Station::query()->whereKey($stationId)->where('outlet_id', $row['outlet_id'])->exists()) {
                throw ValidationException::withMessages(["outlets.{$i}.station_id" => 'Choose a station of this outlet.']);
            }
            $popular = isset($row['popular_sort']) && $row['popular_sort'] !== '' ? (int) $row['popular_sort'] : null;
            if ($popular !== null && ($popular < 1 || $popular > 99)) {
                throw ValidationException::withMessages(["outlets.{$i}.popular_sort" => 'Use a place from 1 to 99, or leave it empty.']);
            }
            $sold[$row['outlet_id']] = ['station_id' => $stationId, 'popular_sort' => $popular];
        }

        return [$sold, $notSold];
    }

    /**
     * @param  list<PriceRow>  $rows
     * @return array<string, array{outlet_id: ?string, order_type: ?string, price: string}> by "outlet|type"
     *
     * @throws ValidationException
     */
    private function priceRows(array $rows): array
    {
        $prices = [];
        foreach ($rows as $i => $row) {
            if (($row['price'] ?? null) === null || $row['price'] === '') {
                continue;
            }
            $outletId = isset($row['outlet_id']) && $row['outlet_id'] !== '' ? $row['outlet_id'] : null;
            $type = $row['order_type'] ?? null;
            $type = $type instanceof OrderType ? $type->value : ($type === '' ? null : $type);
            if ($outletId === null && $type === null) {
                throw ValidationException::withMessages(["prices.{$i}.order_type" => 'Choose an outlet or an order type; the base price covers the rest.']);
            }
            if ($type !== null && OrderType::tryFrom($type) === null) {
                throw ValidationException::withMessages(["prices.{$i}.order_type" => 'Choose an order type.']);
            }
            $key = ($outletId ?? '*').'|'.($type ?? '*');
            if (isset($prices[$key])) {
                throw ValidationException::withMessages(["prices.{$i}.order_type" => 'This price is already in the list.']);
            }
            $prices[$key] = ['outlet_id' => $outletId, 'order_type' => $type, 'price' => $this->money($row['price'], "prices.{$i}.price", 'Enter the price.')];
        }

        return $prices;
    }

    /**
     * Only the outlets the form listed change: a switched-off outlet is not on the form, so its
     * link (station, Popular place) stays as it is until the outlet is switched on again.
     *
     * @param  array<string, array{station_id: ?string, popular_sort: ?int}>  $sold
     * @param  list<string>  $notSold
     */
    private function saveOutlets(MenuItem $item, array $sold, array $notSold): void
    {
        if ($notSold !== []) {
            $item->outlets()->whereIn('outlet_id', $notSold)->delete();
        }
        foreach ($sold as $outletId => $row) {
            MenuItemOutlet::query()->updateOrCreate(
                ['menu_item_id' => $item->getKey(), 'outlet_id' => $outletId],
                $row,
            );
        }
    }

    /**
     * @param  array<string, array{outlet_id: ?string, order_type: ?string, price: string}>  $prices
     * @return list<array{price: string, old: ?string, new: ?string}>
     */
    private function savePrices(MenuItem $item, array $prices, User $by): array
    {
        $changes = [];
        $existing = $item->prices()->get()->keyBy(fn (MenuItemPrice $p): string => ($p->outlet_id ?? '*').'|'.($p->order_type->value ?? '*'));

        foreach ($existing as $key => $price) {
            if (! isset($prices[$key])) {
                $changes[] = ['price' => $key, 'old' => $price->price, 'new' => null];
                $price->delete();
            }
        }
        foreach ($prices as $key => $row) {
            $price = $existing->get($key) ?? new MenuItemPrice(['menu_item_id' => $item->getKey(), 'outlet_id' => $row['outlet_id'], 'order_type' => $row['order_type']]);
            $old = $price->exists ? $price->price : null;
            $price->fill(['price' => $row['price']])->forceFill(['updated_by' => $by->getKey(), 'origin' => 'edge'])->save();
            if ($old !== $price->price) {
                $changes[] = ['price' => $key, 'old' => $old, 'new' => $price->price];
            }
        }

        return $changes;
    }
}
