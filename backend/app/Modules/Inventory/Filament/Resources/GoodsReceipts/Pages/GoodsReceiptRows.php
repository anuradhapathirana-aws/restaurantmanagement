<?php

namespace App\Modules\Inventory\Filament\Resources\GoodsReceipts\Pages;

use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\GoodsReceiptLine;
use App\Modules\Inventory\Support\StockLedger;

/** Turns a GRN's lines into the form's rows and the form back into SaveGoodsReceipt's data. */
final class GoodsReceiptRows
{
    /** @return list<array<string, mixed>> */
    public static function fromRecord(GoodsReceipt $receipt): array
    {
        return $receipt->lines()->orderBy('id')->get()->map(fn (GoodsReceiptLine $line): array => [
            'stock_item_id' => $line->stock_item_id,
            'stock_item_unit_id' => $line->stock_item_unit_id,
            'qty' => StockLedger::trim($line->qty),
            'unit_price' => rtrim(rtrim($line->unit_price, '0'), '.'),
            'tax_rate_id' => $line->tax_rate_id,
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{supplier_id: string, stock_location_id: string, supplier_invoice_no: ?string, invoice_date: ?string, note: ?string, lines: list<array{stock_item_id: string, stock_item_unit_id: ?string, qty: string, unit_price: string, tax_rate_id: ?string}>}
     */
    public static function toAction(array $data): array
    {
        return [
            'supplier_id' => (string) ($data['supplier_id'] ?? ''),
            'stock_location_id' => (string) ($data['stock_location_id'] ?? ''),
            'supplier_invoice_no' => StockDocumentForm::blank($data['supplier_invoice_no'] ?? null),
            'invoice_date' => StockDocumentForm::blank($data['invoice_date'] ?? null),
            'note' => StockDocumentForm::blank($data['note'] ?? null),
            'lines' => array_values(array_map(fn (array $row): array => [
                'stock_item_id' => (string) ($row['stock_item_id'] ?? ''),
                'stock_item_unit_id' => StockDocumentForm::blank($row['stock_item_unit_id'] ?? null),
                'qty' => (string) ($row['qty'] ?? ''),
                'unit_price' => (string) ($row['unit_price'] ?? ''),
                'tax_rate_id' => StockDocumentForm::blank($row['tax_rate_id'] ?? null),
            ], (array) ($data['lines'] ?? []))),
        ];
    }
}
