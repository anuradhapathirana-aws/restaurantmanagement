<?php

namespace App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages;

use App\Modules\Inventory\Enums\AdjustmentType;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockAdjustmentLine;
use App\Modules\Inventory\Support\StockLedger;
use Brick\Math\BigDecimal;

/**
 * Turns an adjustment's lines into the form's rows and the form back into SaveStockAdjustment's
 * data. Quantities that only go out are kept negative but shown as typed: positive.
 */
final class StockAdjustmentRows
{
    /** @return list<array<string, mixed>> */
    public static function fromRecord(StockAdjustment $adjustment): array
    {
        return $adjustment->lines()->orderBy('id')->get()->map(fn (StockAdjustmentLine $line): array => [
            'stock_item_id' => $line->stock_item_id,
            'stock_item_unit_id' => $line->stock_item_unit_id,
            'qty' => StockLedger::trim($adjustment->type->takesOutOnly() ? BigDecimal::of($line->qty)->abs() : $line->qty),
            'unit_cost' => $line->unit_cost === null ? null : rtrim(rtrim($line->unit_cost, '0'), '.'),
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, stock_location_id: string, department_id: ?string, note: ?string, lines: list<array{stock_item_id: string, stock_item_unit_id: ?string, qty: string, unit_cost: ?string}>}
     */
    public static function toAction(array $data): array
    {
        $type = $data['type'] ?? '';

        return [
            'type' => $type instanceof AdjustmentType ? $type->value : (string) $type,
            'stock_location_id' => (string) ($data['stock_location_id'] ?? ''),
            'department_id' => StockDocumentForm::blank($data['department_id'] ?? null),
            'note' => StockDocumentForm::blank($data['note'] ?? null),
            'lines' => array_values(array_map(fn (array $row): array => [
                'stock_item_id' => (string) ($row['stock_item_id'] ?? ''),
                'stock_item_unit_id' => StockDocumentForm::blank($row['stock_item_unit_id'] ?? null),
                'qty' => (string) ($row['qty'] ?? ''),
                'unit_cost' => StockDocumentForm::blank($row['unit_cost'] ?? null),
            ], (array) ($data['lines'] ?? []))),
        ];
    }
}
