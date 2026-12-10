<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockItemKind;
use App\Modules\Inventory\Enums\UnitDimension;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockItemLocation;
use App\Modules\Inventory\Models\StockItemUnit;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\Audit;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Stock items: the item, its packs (buy, count and scan in) and its settings
 * per location (par, reorder level, bin), saved together (inventory-plan §3).
 * - Stock is kept in a base unit (g, ml or pcs); retail items in pcs, since one sale takes one.
 * - The base unit can't change once the item has stock movements.
 * - A barcode is unique across items and packs.
 * - A pack already used on a stock document can't be removed.
 */
final class SaveStockItem
{
    /** Document lines that point at a pack. */
    private const PACK_TABLES = ['goods_receipt_lines', 'stock_transfer_lines', 'stock_adjustment_lines'];

    /**
     * @param  array{
     *     code: string, name: string, stock_category_id: string, kind: string|StockItemKind, base_unit_id: string,
     *     barcode?: string|null, shelf_life_days?: int|string|null, purchase_tax_rate_id?: string|null, is_active?: bool,
     *     packs?: list<array{id?: string|null, label: string, factor_to_base: string|int|float, barcode?: string|null, is_purchase_default?: bool, is_count_default?: bool}>,
     *     locations?: list<array{stock_location_id: string, par_level?: string|int|float|null, reorder_level?: string|int|float|null, reorder_qty?: string|int|float|null, bin?: string|null, is_stocked?: bool}>,
     * }  $data
     *
     * @throws ValidationException
     */
    public function handle(?StockItem $item, array $data, User $by): StockItem
    {
        $item ??= new StockItem;

        return DB::transaction(function () use ($item, $data, $by): StockItem {
            $code = trim($data['code']);
            $kind = $data['kind'] instanceof StockItemKind ? $data['kind'] : StockItemKind::from($data['kind']);
            $barcode = self::blank($data['barcode'] ?? null);
            $packs = $data['packs'] ?? [];

            if (StockItem::withTrashed()->where('code', $code)->whereKeyNot($item->getKey())->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => 'Another stock item already has this code.']);
            }

            $unit = Unit::query()->find($data['base_unit_id']);
            if ($unit === null || ! $unit->is_base) {
                throw ValidationException::withMessages(['base_unit_id' => 'Choose a base unit: g, ml or pcs.']);
            }
            if ($kind === StockItemKind::Retail && $unit->dimension !== UnitDimension::Count) {
                throw ValidationException::withMessages(['base_unit_id' => 'Retail items are kept in pcs, because each sale takes one.']);
            }
            if ($item->exists && $item->base_unit_id !== $unit->getKey()
                && StockMovement::query()->where('stock_item_id', $item->getKey())->exists()) {
                throw ValidationException::withMessages(['base_unit_id' => 'This item already has stock movements, so its base unit can\'t change.']);
            }

            $this->checkBarcodes($item, $barcode, $packs);

            $isNew = ! $item->exists;
            $item->fill([
                'code' => $code,
                'name' => trim($data['name']),
                'stock_category_id' => $data['stock_category_id'],
                'kind' => $kind,
                'base_unit_id' => $unit->getKey(),
                'barcode' => $barcode,
                'shelf_life_days' => self::blank($data['shelf_life_days'] ?? null) === null ? null : (int) $data['shelf_life_days'],
                'purchase_tax_rate_id' => self::blank($data['purchase_tax_rate_id'] ?? null),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'updated_by' => $by->getKey(),
            ]);
            $old = array_intersect_key($item->getOriginal(), $item->getDirty());
            $item->save();

            $this->savePacks($item, $packs);
            $this->saveLocations($item, $data['locations'] ?? []);
            Audit::saved($item, $by, $isNew, $old, "Stock item {$item->code} {$item->name}");

            return $item;
        });
    }

    /** @param  list<array<string, mixed>>  $packs */
    private function checkBarcodes(StockItem $item, ?string $barcode, array $packs): void
    {
        $ownPackIds = $item->exists ? $item->packs()->pluck('id')->all() : [];
        $codes = array_values(array_filter([$barcode, ...array_map(fn (array $p): ?string => self::blank($p['barcode'] ?? null), $packs)]));

        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages(['barcode' => 'The same barcode is used twice on this item.']);
        }
        foreach ($codes as $code) {
            $onItem = StockItem::withTrashed()->where('barcode', $code)->whereKeyNot($item->getKey())->exists();
            $onPack = StockItemUnit::query()->where('barcode', $code)->whereKeyNot($ownPackIds)->exists();
            if ($onItem || $onPack) {
                throw ValidationException::withMessages(['barcode' => "Barcode {$code} already belongs to another stock item."]);
            }
        }
    }

    /** @param  list<array{id?: string|null, label: string, factor_to_base: string|int|float, barcode?: string|null, is_purchase_default?: bool, is_count_default?: bool}>  $packs */
    private function savePacks(StockItem $item, array $packs): void
    {
        if (count(array_filter($packs, fn (array $p): bool => (bool) ($p['is_purchase_default'] ?? false))) > 1) {
            throw ValidationException::withMessages(['packs' => 'Only one pack can be the one you usually buy in.']);
        }
        if (count(array_filter($packs, fn (array $p): bool => (bool) ($p['is_count_default'] ?? false))) > 1) {
            throw ValidationException::withMessages(['packs' => 'Only one pack can be the one you usually count in.']);
        }

        $kept = [];
        foreach ($packs as $row) {
            $factor = BigDecimal::of((string) ($row['factor_to_base'] ?: '0'));
            if (! $factor->isPositive()) {
                throw ValidationException::withMessages(['packs' => 'Enter how many base units are in each pack.']);
            }
            $pack = ($row['id'] ?? null) ? $item->packs()->find($row['id']) : null;
            $pack ??= new StockItemUnit(['stock_item_id' => $item->getKey()]);
            $pack->fill([
                'label' => trim($row['label']),
                'factor_to_base' => (string) $factor,
                'barcode' => self::blank($row['barcode'] ?? null),
                'is_purchase_default' => (bool) ($row['is_purchase_default'] ?? false),
                'is_count_default' => (bool) ($row['is_count_default'] ?? false),
            ]);
            $pack->save();
            $kept[] = $pack->getKey();
        }

        foreach ($item->packs()->whereKeyNot($kept)->get() as $removed) {
            foreach (self::PACK_TABLES as $table) {
                if (DB::table($table)->where('stock_item_unit_id', $removed->getKey())->exists()) {
                    throw ValidationException::withMessages(['packs' => "Pack \"{$removed->label}\" is used on stock documents, so it can't be removed."]);
                }
            }
            $removed->delete();
        }
    }

    /** @param  list<array{stock_location_id: string, par_level?: string|int|float|null, reorder_level?: string|int|float|null, reorder_qty?: string|int|float|null, bin?: string|null, is_stocked?: bool}>  $rows */
    private function saveLocations(StockItem $item, array $rows): void
    {
        $ids = array_column($rows, 'stock_location_id');
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['locations' => 'Each location can be listed once.']);
        }

        foreach ($rows as $row) {
            $setting = StockItemLocation::query()->firstOrNew(['stock_item_id' => $item->getKey(), 'stock_location_id' => $row['stock_location_id']]);
            $setting->fill([
                'par_level' => self::quantity($row['par_level'] ?? null),
                'reorder_level' => self::quantity($row['reorder_level'] ?? null),
                'reorder_qty' => self::quantity($row['reorder_qty'] ?? null),
                'bin' => self::blank($row['bin'] ?? null),
                'is_stocked' => (bool) ($row['is_stocked'] ?? true),
            ]);
            $setting->save();
        }
        // Settings rows hold no stock, so a location taken off the list just loses them.
        StockItemLocation::query()->where('stock_item_id', $item->getKey())->whereNotIn('stock_location_id', $ids)->delete();
    }

    private static function quantity(string|int|float|null $value): ?string
    {
        $value = self::blank($value);
        if ($value === null) {
            return null;
        }
        $quantity = BigDecimal::of($value);
        if ($quantity->isNegative()) {
            throw ValidationException::withMessages(['locations' => 'Par and reorder levels can\'t be below zero.']);
        }

        return (string) $quantity->toScale(3);
    }

    private static function blank(string|int|float|null $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
