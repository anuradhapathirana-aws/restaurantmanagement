<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Models\GoodsReceipt;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\DocumentLine;
use App\Modules\Menu\Models\TaxRate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Goods received: a draft GRN and its lines (inventory-plan §5). The number
 * (GRN-000123) is taken when it is first saved. Each line's total is qty × price per pack before
 * tax; its tax is that total × the line's tax rate. Nothing moves until PostGoodsReceipt.
 */
final class SaveGoodsReceipt
{
    public function __construct(private readonly TakeNumber $numbers) {}

    /**
     * @param  array{
     *     supplier_id: string, stock_location_id: string, supplier_invoice_no?: string|null, invoice_date?: string|null, note?: string|null,
     *     lines: list<array{stock_item_id: string, stock_item_unit_id?: string|null, qty: string|int|float, unit_price: string|int|float, tax_rate_id?: string|null, batch_no?: string|null, expiry_date?: string|null}>,
     * }  $data
     *
     * @throws ValidationException
     */
    public function handle(?GoodsReceipt $receipt, array $data, User $by): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt, $data, $by): GoodsReceipt {
            $receipt = $receipt === null ? new GoodsReceipt : GoodsReceipt::query()->lockForUpdate()->findOrFail($receipt->getKey());
            if ($receipt->exists && $receipt->status !== StockDocStatus::Draft) {
                throw ValidationException::withMessages(['lines' => "{$receipt->number} is {$receipt->status->getLabel()}, so it can't be changed."]);
            }

            $supplier = Supplier::query()->find($data['supplier_id']);
            if ($supplier === null || ! $supplier->is_active) {
                throw ValidationException::withMessages(['supplier_id' => 'Choose an active supplier.']);
            }
            $location = StockLocation::query()->find($data['stock_location_id']);
            if ($location === null || ! $location->is_active) {
                throw ValidationException::withMessages(['stock_location_id' => 'Choose an active stock location.']);
            }

            $lines = $this->lines($data['lines']);
            $subtotal = array_reduce($lines, fn (BigDecimal $sum, array $l): BigDecimal => $sum->plus($l['line_total']), BigDecimal::zero());
            $tax = array_reduce($lines, fn (BigDecimal $sum, array $l): BigDecimal => $sum->plus($l['tax_amount']), BigDecimal::zero());

            $isNew = ! $receipt->exists;
            $receipt->fill([
                'supplier_id' => $supplier->getKey(),
                'stock_location_id' => $location->getKey(),
                'supplier_invoice_no' => self::blank($data['supplier_invoice_no'] ?? null),
                'invoice_date' => self::blank($data['invoice_date'] ?? null),
                'note' => self::blank($data['note'] ?? null),
                'subtotal' => (string) $subtotal,
                'tax_amount' => (string) $tax,
                'total' => (string) $subtotal->plus($tax),
            ]);
            if ($isNew) {
                $receipt->number = $this->numbers->handle(DocumentType::GoodsReceipt);
                $receipt->status = StockDocStatus::Draft;
                $receipt->created_by = $by->getKey();
            }
            $old = array_intersect_key($receipt->getOriginal(), $receipt->getDirty());
            $receipt->save();

            $receipt->lines()->delete();
            foreach ($lines as $line) {
                $receipt->lines()->create(array_map(fn (mixed $v): mixed => $v instanceof BigDecimal ? (string) $v : $v, $line));
            }

            Audit::saved($receipt, $by, $isNew, $old, "Goods received {$receipt->number}");

            return $receipt;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function lines(array $rows): array
    {
        DocumentLine::requireSome($rows);
        $lines = [];
        foreach ($rows as $i => $row) {
            $item = DocumentLine::item(self::blank($row['stock_item_id'] ?? null), $i + 1);
            $packId = self::blank($row['stock_item_unit_id'] ?? null);
            $factor = DocumentLine::factor($item, $packId, $i + 1);
            $qty = DocumentLine::quantity($row['qty'] ?? null, $i + 1);
            $price = DocumentLine::money($row['unit_price'] ?? '', $i + 1, 'price');

            $taxRateId = self::blank($row['tax_rate_id'] ?? null);
            $rate = $taxRateId === null ? null : TaxRate::query()->find($taxRateId);
            if ($taxRateId !== null && $rate === null) {
                throw DocumentLine::refuse($i + 1, 'choose a tax rate from the list.');
            }

            $lineTotal = $qty->multipliedBy($price)->toScale(2, RoundingMode::HalfUp);
            $lines[] = [
                'stock_item_id' => $item->getKey(),
                'stock_item_unit_id' => $packId,
                'qty' => $qty,
                'base_qty' => $qty->multipliedBy($factor)->toScale(3, RoundingMode::HalfUp),
                'unit_price' => $price,
                'tax_rate_id' => $rate?->getKey(),
                'tax_amount' => $rate === null ? BigDecimal::of('0.00')
                    : $lineTotal->multipliedBy($rate->rate)->dividedBy(100, 2, RoundingMode::HalfUp),
                'line_total' => $lineTotal,
                'batch_no' => self::blank($row['batch_no'] ?? null),
                'expiry_date' => self::blank($row['expiry_date'] ?? null),
            ];
        }

        return $lines;
    }

    private static function blank(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
