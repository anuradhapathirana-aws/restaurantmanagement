<?php

namespace App\Modules\Inventory\Actions;

use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Models\User;
use App\Modules\Inventory\Enums\AdjustmentType;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\DocumentLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Inventory → Adjustments: a draft adjustment and its lines (inventory-plan §5).
 * - Opening stock adds, at a cost per pack the user enters.
 * - Waste, staff meal, damage and department issue take out: the quantity is entered as a
 *   positive number and kept negative. A department issue names the department.
 * - A correction adds or takes out (signed quantity); one that adds may carry a cost.
 * - Every type except opening stock says why, in the note (F14 D6).
 * The number (ADJ-000123) is taken when it is first saved. Nothing moves until PostStockAdjustment.
 */
final class SaveStockAdjustment
{
    public function __construct(private readonly TakeNumber $numbers) {}

    /**
     * @param  array{
     *     type: string|AdjustmentType, stock_location_id: string, department_id?: string|null, note?: string|null,
     *     lines: list<array{stock_item_id: string, stock_item_unit_id?: string|null, qty: string|int|float, unit_cost?: string|int|float|null}>,
     * }  $data  qty as the user enters it: positive, except a correction that takes out
     *
     * @throws ValidationException
     */
    public function handle(?StockAdjustment $adjustment, array $data, User $by): StockAdjustment
    {
        return DB::transaction(function () use ($adjustment, $data, $by): StockAdjustment {
            $adjustment = $adjustment === null ? new StockAdjustment : StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->getKey());
            if ($adjustment->exists && $adjustment->status !== StockDocStatus::Draft) {
                throw ValidationException::withMessages(['lines' => "{$adjustment->number} is {$adjustment->status->getLabel()}, so it can't be changed."]);
            }

            $type = $data['type'] instanceof AdjustmentType ? $data['type'] : AdjustmentType::from($data['type']);
            $location = StockLocation::query()->find($data['stock_location_id']);
            if ($location === null || ! $location->is_active) {
                throw ValidationException::withMessages(['stock_location_id' => 'Choose an active stock location.']);
            }

            $departmentId = self::blank($data['department_id'] ?? null);
            if ($type === AdjustmentType::DepartmentIssue) {
                $department = $departmentId === null ? null : Department::query()->find($departmentId);
                if ($department === null || ! $department->is_active) {
                    throw ValidationException::withMessages(['department_id' => 'Choose the department the stock is issued to.']);
                }
            } else {
                $departmentId = null;
            }

            $note = self::blank($data['note'] ?? null);
            if ($note === null && $type !== AdjustmentType::Opening) {
                throw ValidationException::withMessages(['note' => 'Say why the stock is being adjusted.']);
            }

            $lines = $this->lines($type, $data['lines']);

            $isNew = ! $adjustment->exists;
            $adjustment->fill([
                'type' => $type,
                'stock_location_id' => $location->getKey(),
                'department_id' => $departmentId,
                'note' => $note,
            ]);
            if ($isNew) {
                $adjustment->number = $this->numbers->handle(DocumentType::StockAdjustment);
                $adjustment->status = StockDocStatus::Draft;
                $adjustment->created_by = $by->getKey();
            }
            $old = array_intersect_key($adjustment->getOriginal(), $adjustment->getDirty());
            $adjustment->save();

            $adjustment->lines()->delete();
            foreach ($lines as $line) {
                $adjustment->lines()->create($line);
            }

            Audit::saved($adjustment, $by, $isNew, $old, "{$type->getLabel()} {$adjustment->number}");

            return $adjustment;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{stock_item_id: string, stock_item_unit_id: ?string, qty: string, unit_cost: ?string}>
     */
    private function lines(AdjustmentType $type, array $rows): array
    {
        DocumentLine::requireSome($rows);
        $lines = [];
        foreach ($rows as $i => $row) {
            $item = DocumentLine::item(self::blank($row['stock_item_id'] ?? null), $i + 1);
            $packId = self::blank($row['stock_item_unit_id'] ?? null);
            DocumentLine::factor($item, $packId, $i + 1);
            $qty = DocumentLine::quantity($row['qty'] ?? null, $i + 1, positive: $type !== AdjustmentType::Correction);
            if ($type->takesOutOnly()) {
                $qty = $qty->negated();
            }

            $cost = self::blank($row['unit_cost'] ?? null);
            if ($type === AdjustmentType::Opening && $cost === null) {
                throw DocumentLine::refuse($i + 1, 'enter what one costs.');
            }
            $keepsCost = $type === AdjustmentType::Opening || ($type === AdjustmentType::Correction && $qty->isPositive());

            $lines[] = [
                'stock_item_id' => $item->getKey(),
                'stock_item_unit_id' => $packId,
                'qty' => (string) $qty,
                'unit_cost' => $keepsCost && $cost !== null ? (string) DocumentLine::money($cost, $i + 1, 'cost') : null,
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
