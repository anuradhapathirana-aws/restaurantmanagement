<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockAdjustmentLine;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\DocumentLine;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a draft adjustment (inventory-plan §5): one movement per line, of the adjustment's type,
 * in base units. A line with a cost (opening stock, a correction that adds) comes in at that
 * cost and updates the average; every other line moves at the average cost, which is then
 * written on the line (per pack). A department issue carries its department on each movement.
 */
final class PostStockAdjustment
{
    public function __construct(private readonly StockLedger $ledger) {}

    /** @throws ValidationException */
    public function handle(StockAdjustment $adjustment, User $by): StockAdjustment
    {
        return DB::transaction(function () use ($adjustment, $by): StockAdjustment {
            $adjustment = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->getKey());
            if ($adjustment->status !== StockDocStatus::Draft) {
                throw ValidationException::withMessages(['lines' => "{$adjustment->number} is {$adjustment->status->getLabel()}, so it can't be posted."]);
            }

            $lines = $adjustment->lines()->with('stockItem')->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
            }

            $factors = [];
            $entries = [];
            foreach ($lines->values() as $i => $line) {
                /** @var StockAdjustmentLine $line */
                $factor = DocumentLine::factor($line->stockItem, $line->stock_item_unit_id, $i + 1);
                $factors[$line->getKey()] = $factor;
                $entries[] = new StockEntry(
                    $line->stock_item_id,
                    $adjustment->stock_location_id,
                    $adjustment->type->movementType(),
                    (string) BigDecimal::of($line->qty)->multipliedBy($factor)->toScale(3, RoundingMode::HalfUp),
                    $line,
                    unitCost: $line->unit_cost === null ? null : (string) BigDecimal::of($line->unit_cost)->dividedBy($factor, 4, RoundingMode::HalfUp),
                    departmentId: $adjustment->department_id,
                );
            }

            foreach ($this->ledger->post($entries, $by) as $movement) {
                /** @var StockMovement $movement */
                $line = $lines->firstWhere('id', $movement->source_id);
                if ($line !== null && $line->unit_cost === null) {
                    $line->forceFill(['unit_cost' => (string) BigDecimal::of($movement->unit_cost)->multipliedBy($factors[$line->getKey()])->toScale(4, RoundingMode::HalfUp)])->save();
                }
            }

            $adjustment->forceFill(['status' => StockDocStatus::Posted, 'posted_by' => $by->getKey(), 'posted_at' => now()])->save();
            Audit::document($adjustment, $by, 'posted', "{$adjustment->type->getLabel()} {$adjustment->number} posted");

            return $adjustment;
        });
    }
}
