<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockAdjustmentLine;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\Audit;
use App\Modules\Inventory\Support\DocumentLine;
use App\Modules\Inventory\Support\StockApprovals;
use App\Modules\Inventory\Support\StockEntry;
use App\Modules\Inventory\Support\StockLedger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a draft adjustment (inventory-plan §5): one movement per line, of the adjustment's type,
 * in base units. A line with a cost (opening stock, a correction that adds) comes in at that
 * cost and updates the average; every other line moves at the average cost, which is then
 * written on the line (per pack). A department issue carries its department on each movement.
 *
 * Worth more than inventory.adjustment_approval_threshold, it needs a manager (F14 D1): the
 * person posting holds inventory.approve, or a manager's PIN and a reason come with it.
 */
final class PostStockAdjustment
{
    private const THRESHOLD = 'inventory.adjustment_approval_threshold';

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly StockApprovals $approvals,
    ) {}

    /**
     * @param  string|null  $pin  a manager's PIN, for an adjustment above the threshold
     *
     * @throws ValidationException
     */
    public function handle(StockAdjustment $adjustment, User $by, ?string $pin = null, ?string $approvalReason = null): StockAdjustment
    {
        $approver = $this->approvals->approver($by, $pin);

        return DB::transaction(function () use ($adjustment, $by, $approver, $approvalReason): StockAdjustment {
            $adjustment = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->getKey());
            if ($adjustment->status !== StockDocStatus::Draft) {
                throw ValidationException::withMessages(['lines' => "{$adjustment->number} is {$adjustment->status->getLabel()}, so it can't be posted."]);
            }

            $lines = $adjustment->lines()->with(['stockItem', 'pack'])->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
            }

            $approval = $this->approvals->record($adjustment, ApprovalAction::StockAdjust, self::value($lines), self::THRESHOLD, $by, $approver, $approvalReason);

            $factors = [];
            $entries = [];
            foreach ($lines->values() as $i => $line) {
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

            $adjustment->forceFill([
                'status' => StockDocStatus::Posted,
                'posted_by' => $by->getKey(),
                'posted_at' => now(),
                'approval_id' => $approval?->getKey(),
            ])->save();
            Audit::document($adjustment, $by, 'posted', "{$adjustment->type->getLabel()} {$adjustment->number} posted");

            return $adjustment;
        });
    }

    /** True when posting this draft needs a manager's PIN from $by (the Post pop-up then asks for it). */
    public function needsApproval(StockAdjustment $adjustment, User $by): bool
    {
        return $this->approvals->needed(self::value($adjustment->lines()->with(['stockItem', 'pack'])->get()), self::THRESHOLD, $by);
    }

    /**
     * What the adjustment is worth: every line's quantity at its own cost, or the average cost,
     * added up without signs (taking out 10,000 and putting back 10,000 is 20,000 of changes).
     *
     * @param  Collection<int, StockAdjustmentLine>  $lines
     */
    private static function value(Collection $lines): BigDecimal
    {
        return $lines->reduce(function (BigDecimal $sum, StockAdjustmentLine $line): BigDecimal {
            $factor = $line->stock_item_unit_id === null ? BigDecimal::one() : BigDecimal::of($line->pack->factor_to_base ?? '1');
            $costPerPack = $line->unit_cost ?? BigDecimal::of($line->stockItem->avg_cost)->multipliedBy($factor);

            return $sum->plus(BigDecimal::of($line->qty)->abs()->multipliedBy($costPerPack));
        }, BigDecimal::zero())->toScale(2, RoundingMode::HalfUp);
    }
}
