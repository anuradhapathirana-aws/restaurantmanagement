<?php

namespace App\Modules\Inventory\Filament\Resources\StockItems\Pages;

use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockItemLocation;
use App\Modules\Inventory\Models\StockItemUnit;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\StockLedger;

/** Turns a stock item into the form's rows and back, for CreateStockItem and EditStockItem. */
final class StockItemForm
{
    /** @return list<array{id: string, label: string, factor_to_base: string, barcode: ?string, is_purchase_default: bool, is_count_default: bool}> */
    public static function packRows(StockItem $item): array
    {
        return $item->packs()->orderBy('factor_to_base')->get()->map(fn (StockItemUnit $p): array => [
            'id' => (string) $p->getKey(),
            'label' => $p->label,
            'factor_to_base' => StockLedger::trim($p->factor_to_base),
            'barcode' => $p->barcode,
            'is_purchase_default' => $p->is_purchase_default,
            'is_count_default' => $p->is_count_default,
        ])->values()->all();
    }

    /**
     * One row per active location (and any switched-off one that has settings for this item),
     * with what is on hand there now.
     *
     * @return list<array{stock_location_id: string, location_name: string, on_hand: string, is_stocked: bool, par_level: ?string, reorder_level: ?string, reorder_qty: ?string, bin: ?string}>
     */
    public static function locationRows(?StockItem $item): array
    {
        $settings = $item?->locationSettings()->get()->keyBy('stock_location_id');
        $onHand = $item?->levels()->pluck('on_hand', 'stock_location_id');
        $unit = $item?->baseUnit->code ?? '';

        return StockLocation::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $settings?->keys()->all() ?? []))
            ->orderBy('code')->get()
            ->map(function (StockLocation $location) use ($settings, $onHand, $unit): array {
                /** @var StockItemLocation|null $setting */
                $setting = $settings?->get($location->getKey());
                $qty = $onHand?->get($location->getKey());

                return [
                    'stock_location_id' => (string) $location->getKey(),
                    'location_name' => $location->name,
                    'on_hand' => $qty === null ? '–' : trim(StockLedger::trim((string) $qty).' '.$unit),
                    'is_stocked' => $setting !== null && $setting->is_stocked,
                    'par_level' => $setting?->par_level === null ? null : StockLedger::trim($setting->par_level),
                    'reorder_level' => $setting?->reorder_level === null ? null : StockLedger::trim($setting->reorder_level),
                    'reorder_qty' => $setting?->reorder_qty === null ? null : StockLedger::trim($setting->reorder_qty),
                    'bin' => $setting?->bin,
                ];
            })->values()->all();
    }

    /**
     * The form's data as SaveStockItem takes it. A location row with nothing set and not stocked
     * there is left out (its settings row is removed).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toAction(array $data): array
    {
        $data['packs'] = array_values((array) ($data['packs'] ?? []));
        $data['locations'] = array_values(array_filter(array_map(fn (array $row): array => [
            'stock_location_id' => (string) $row['stock_location_id'],
            'is_stocked' => (bool) ($row['is_stocked'] ?? false),
            'par_level' => $row['par_level'] ?? null,
            'reorder_level' => $row['reorder_level'] ?? null,
            'reorder_qty' => $row['reorder_qty'] ?? null,
            'bin' => $row['bin'] ?? null,
        ], (array) ($data['locations'] ?? [])), fn (array $row): bool => $row['is_stocked']
            || filled($row['par_level']) || filled($row['reorder_level']) || filled($row['reorder_qty']) || filled($row['bin'])));

        return $data;
    }
}
